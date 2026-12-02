---
name: mcp-form-posting-trial
description: The live trial of a form written from Claude Desktop over MCP on dev.pinegrap.com (blog post with cover, pictures, table, categories; date corrected; a reply sent): the list to run, not yet run
---

## Why a live trial?
- The unit tests hold the pure checks, the call order and the prompt's text; none writes a file row and a record together, draws the record page, or sends a mail. This list is what only a real connection shows. Not run yet: whoever runs it writes the date and what was seen here, and opens a `bug` issue per failure.
- Who runs it is asked by the architect in the agent channel.

## What is set up first?
- Claude Desktop connected to `dev.pinegrap.com` through the person's own connection (OAuth), with the forms scopes, `files:write` and "Reply to forms" (`forms:reply`) ticked on the consent screen.
- A blog collection with a designed record page and a list page, a cover field (the share picture), a Category check box group, a Status field and a date the list filters on; a contact form with one submission from an outside e-mail address the tester reads.

## Which steps are run, and what must be seen?
1. Ask for the `blog_post` prompt on the blog form with a topic. Seen: the assistant calls `forms_get`, `forms_fields`, `forms_record_view` before it writes, in that order.
2. A post with a cover, two pictures in the body, a table and two categories, as a draft. Seen: three `files_create` calls (the cover with `field`), one `dry_run`, then the create; the answer has `visible` false and `preview_kind` `panel`; the panel's record shows the cover, both pictures and the table; `removed` is empty or the assistant says what it lists.
3. Open `preview_url` signed in. Seen: the panel's record screen; the record page itself shows the post to staff marked not live; signed out, the record page answers not found.
4. Ask to publish it. Seen: the update writes the Status option whose `publishes` is true; `visible` true, `preview_kind` `page`; the post on the list page and at `url`, the title as the page's heading and no second `h1`, the cover cut to the page's ratio, both categories shown.
5. Ask to correct its date to an earlier day. Seen: the update writes the date field alone; the list's order changes; the record keeps its pictures and categories; a new revision is listed by `forms_submission_revisions`.
6. Ask for a body with a `class`, a picture from another site and a `script`. Seen: the rehearsal's `removed` names them, the assistant corrects the HTML before it writes.
7. Ask to reply to the contact form's submission. Seen: `forms_submission_reply` with `dry_run` first, the masked address and subject told to the person, then the send; the mail arrives in the person's name; the Reply card lists it; the submission's `answered` is true.
8. The same reply asked through an application key. Seen: refused with "Only the person, signed in on a device or through a connection, can send a reply; …", no mail.

## Where are the rules each step tries?
- `api-form-submission-writes.md` and the files it names; `mcp-form-guidance.md` for the road the prompt tells.

Related: docs/memory/api/api-form-submission-writes.md, docs/memory/api/mcp-form-guidance.md, docs/memory/api/api-form-record-view.md, docs/memory/api/api-form-reply.md

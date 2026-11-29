---
name: bug-hunt-areas-screen-help-centre
description: Bug hunt of the help centre's panel screens (screen-help-centre, 2026-11-29): faults fixed, what was read clean, what was left
---

## What was hunted?
- The help centre's parts in the panel, on a sandbox at 1,440 and 390 px, light and dark: a custom form's "Support Request" switch (Edit Page), the chat window's "Make a support request" strip, the support box fields of the box form's Answers tab, the priority, source and resolve-by parts of Communication › Incoming e-mail, and the "Helpful: Yes" / "Helpful: No" columns of the submitted forms list.

## Which faults were fixed? (hunt PR, see the PR number in git log)
- The chat window opened from the Incoming e-mail pane's "Live chat" label (or a dashboard row) had no "Make a support request" button and no address line: `pgChatOpenConversation()` dropped `party_email`, `ip_address` and `page_url` (`workspace/support-chat-request.md`).
- With live chat off, the pane's "Live chat" label was a link that did nothing: the chat window's script is not printed then. It is a plain label now (`workspace/mail-priority-source.md`).
- A refused save of Edit Page (Support Request on without a box or an address field) came back with the switch off and the lists empty: the section drew the stored choice. It draws what was posted now (`workspace/support-form-request.md`).

## What was read clean?
- The list's priority badge, source label, first-answer and resolve-by marks, long names and subjects at 390 px; the toolbar's Priority filter and an empty result; the pane's Priority select saving with its message, and none for a plain box.
- The box form's "Resolve within (hours)" and hours per priority, wide and narrow.
- The chat strip: boxes, Cancel, a made request, the second click "already request #T…".
- The "Helpful" columns and the phone card of the record list; a deleted record's Form link ends on "Record not found".

## What was left?
- The Incoming e-mail toolbar's Priority filter and the pane's Priority select share the name "Priority". The designer's "Offer articles from" and "Search only in" were not opened (`style_designer.src.js` is left alone).

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workflow/bug-hunt-areas-help-centre.md

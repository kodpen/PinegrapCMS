---
name: mail-stale-screen
description: Two people on one e-mail conversation (#19034): Send tells who wrote since the screen was drawn, Send anyway sends; a status or holder set on an old screen is refused; seen, seen_in, holder_was
---

## What does Send ask?
- Reply by e-mail posts `seen`, the newest mail its writer had before them: the pane's (`ws_mail_pane_tools()`), a draft's (the newest when it was last saved, `ws_mail_draft_open()`), else the form's (`ws_mail_answer_form()`).
- When the customer wrote or a colleague answered after it, `ws_mail_reply_moved()` refuses once with code `moved`: who, when and the first 200 characters, in the drawer's yellow box, with "Send anyway" and "Keep writing". Send anyway answers what was told; a still newer mail asks again.
- The writer's own mails, automatic answers, drafts and mails that did not leave are not told. Nothing is told to a person who may not answer there.
- Why: two people with the conversation open sent the customer two answers, and an answer written before the customer's next mail put that mail off the Open list as answered.

## What is refused in the status and holder selects?
- `ws_mail_state_stale()` (pure): Closed or Waiting while a mail of the customer came that the screen did not show (`seen_in`, the `last_in` of `mail_state`), and a holder chosen over one it did not show (`holder_was`). The screen is drawn again with what it missed; the same choice then goes through.
- Opening a conversation and a priority are never refused.
- Two who take it at the same moment: the UPDATE names the holder it read, the second is told.

## Who is not asked?
- A caller that sends none of the three: the API, a page drawn before the update. A card of Pinegrap AI compares by itself what it was proposed on (`pinegrap-ai-mail-state.md`, `pinegrap-ai-workspace-writes-more.md`). WhatsApp and SMS answers are not asked for `seen`.
- A mail written over the hours of Send later is asked when it is set, not when it leaves.

Tests: `tests/workspace_mail_three_colleagues_test.php`; walked with two signed-in browsers on a sandbox.

Related: docs/memory/workspace/mail-reply.md, docs/memory/workspace/mail-status.md, docs/memory/ui/two-people-one-record-hunt.md

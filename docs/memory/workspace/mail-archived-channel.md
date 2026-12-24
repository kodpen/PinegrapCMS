---
name: mail-archived-channel
description: A customer's e-mail answer to a conversation left in an archived channel opens a new conversation in the mailbox's channel (#19054); what it carries over, when the reading of a mailbox still stops
---

## Where does an answer to a conversation in an archived channel go?
- Into a new conversation in the channel a new mail would go to (`ws_mail_route_channel()`: a route's, else the mailbox's own). `ws_mail_ingest()` asks `ws_mail_phone_ingest_place()`, the rule WhatsApp and SMS messages follow.
- It is a new conversation in every way: open, held by nobody, the mailbox's rules and automatic answer run, the contact comes from the sender's checked address.
- Nothing is carried over: the old conversation keeps its status, holder, reminders and mails in the archived channel. An answer waiting there for its Send later time turns into its draft at that time, as nobody may write in an archived channel (`mail-send-later.md`).
- The customer's next answer joins the new conversation when it answers a mail of it. One that names only mails of the old conversation opens another.

## When does the reading of a mailbox still stop?
- When the mailbox's own channel is missing or archived: `refused` / `no_channel`, and `ws_mail_fetch_outcome()` stops the run before that mail, so nothing is lost until another channel is chosen.

## Why?
- Symptom fixed: a mailbox was moved to another channel and the old one archived; the first customer who answered an old conversation was refused, and every later mail of the mailbox waited behind that one at each run. The mailbox's card said its channel was missing or archived, although it was open.

Tests: `tests/workspace_mail_three_colleagues_test.php`, `tests/workspace_mail_phone_ingest_test.php`.

Related: docs/memory/workspace/mail-routing.md, docs/memory/workspace/mail-ingest.md, docs/memory/workspace/mail-fetch.md

---
name: mail-three-colleagues-hunt
description: Bug hunt of one customer e-mail conversation three colleagues handle at once (2026-12-23, #19034): eight faults fixed, what read clean, what was left
---

## What was walked?
- A sandbox with one support box (mails put in through `ws_mail_ingest()`), three accounts, two browsers on one conversation at once: a damaged parcel with two pictures and a colleague in copy, answers from two people, a second mail under a new subject, Send later, Cancel sending, Close, the holder, the search.

## What was fixed? (all tried on the sandbox)
- A cancelled or failed answer left the conversation answered and off the Open list; a colleague's answer was forgotten as the first when another was taken back: `mail-answer-left.md`.
- Two people's answers both went out without a word; Closed was laid over a mail the screen did not show; a holder was taken from a colleague unseen: `mail-stale-screen.md`.
- An answer set for later counted as the first answer from when it was written, and stood above the mail that came before it left: `mail-answer-left.md`.
- "Remind me if no answer comes" on a Send later mail was lost when the customer wrote before it left: `mail-no-answer.md`.
- The list's search found neither a subject changed on the way nor an attachment's name: `mail-list.md`.
- An answer to a conversation in an archived channel stopped the reading of the whole mailbox (#19054): `mail-archived-channel.md`.

## What read clean? (read in the code)
- Recipients: To is always the conversation's customer; Reply to all takes the newest mail's others without the box and the customer; Bcc and Cc survive a draft and Undo.
- An inner note: only messages of `sender_kind` mail reach an outgoing mail, as files or text; the quote is the answered mail's own text.
- A reply's draft sent by two people, Undo against Send now and the job, Send again pressed twice: one claim each.
- Threading: a changed subject and a quoted earlier mail join by the headers; a "thank you" opens a closed conversation, clears `closed_at` and tells its holder.
- The holder who is away (`mail-away-hunt.md`), a reminder for its own person only, unread marks per person.

## What was left?
- Joining two conversations, and tying one to an order or a contact by hand, do not exist: a second address of the same customer opens a conversation of its own. A feature, not a fault.
- Nothing shows that a colleague is writing or keeps a draft on the conversation; Send tells what was sent only.
- WhatsApp and SMS answers do not ask who wrote meanwhile (`mail_phone.php`).
- Not walked: a task made of the conversation and the channel's line, a real mail server, MySQL 8.

Related: docs/memory/workspace/mail-overview.md, docs/memory/ui/two-people-one-record-hunt.md

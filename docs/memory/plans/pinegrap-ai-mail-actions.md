---
name: pinegrap-ai-mail-actions
description: Plan (owner 2026-12-23): Pinegrap AI closes, reopens and hands on e-mail conversations, many at once, and names an e-mail by its subject and sender, never by a number; steps MA1-MA3
priority: 6
---

## Why?
- Owner (2026-12-23): Pinegrap AI reads the mailbox but cannot answer an e-mail or change its status; and it named e-mails "78, 74, 73", numbers that mean nothing to a person: it should name the e-mail itself.
- What he saw: asked to mark thirty automatic notices as needing no answer, it sent him to the E-mails screen; its lists named conversations by id; one answer showed a raw `<<<message 5863>>`.
- What is there: `list_mail` and `read_mail_conversation` read (`workspace/workspace-ai-reading-tools.md`); an answer is proposed as kind `mail_reply`, a draft, a send asks every time (`workspace/pinegrap-ai-workspace-writes-more.md`). No kind changes a conversation's status or holder; the tools' own text still says "Nothing is sent, marked read or assigned"; only `read_mail_conversation` gives the card's tag, and that tag is drawn as "Message #N".

## What is decided?
- A conversation's status and holder are a change Pinegrap AI proposes and the person who asked applies in their own name, by the rule the screen keeps (`ws_mail_conversation_check()`, `workspace/mail-status.md`). It can be undone, so it may go under a leave; a send still asks every time (`workflow/decisions-made-product-234.md`).
- "No answer needed" is status closed. No new status, no schema change; a step that seems to need one stops and asks.
- Many conversations are one proposal, by the bulk module's list (`includes/workspace/bulk.php`), never one card each.
- A plain box keeps no status (`workspace/mail-support-box.md`): the change is refused there with a sentence naming the "Support box" switch.
- In an answer an e-mail is its card's tag, drawn with the subject and the sender. A conversation's id is for the tools, never for a person.

## Which steps are there? (claim as `[plan:pinegrap-ai-mail-actions] MA1 — …`)
The plan's holder marks lines `free`; a line without the word waits. Red tests first; each step opens the Workspace on a sandbox (a support box holding mails) and fills "Screen check".

- MA1 (M) `free` Kind `mail_state` in `ai_ws_kinds.php`: update of status (open, waiting, closed) and holder (me, nobody, a member who may answer).
  - Scopes workspace:read and workspace:write; written by `ws_mail_conversation_set()`; undone to the status and holder it had. The two mail tools mark each conversation as read first (`ws_ai_seen_record()`).
  - The bulk module takes the kind with a list: one card, "Close 25 conversations", its sample rows the subject, the sender and "Open → Closed"; Apply, Dismiss, Undo as every proposal's card (`ui/assistant-panel-cards.md`).
  - The mail tools' text and the kinds' guides say what can be proposed, a state and an answer as a draft; "do it on the E-mails screen" only where a refusal leaves nothing else. Claude keeps its routes.
- MA2 (M) after MA1: naming. `list_mail` gives each conversation's card tag.
  - The message tag of a mail's card is drawn with the subject (cut to 60 letters) as its label and sender · box · time under it, for a reader of its channel; other messages keep "Message #N" (`workspace/message-reference-tag.md`).
  - The tools' text: name an e-mail by its tag; many of one sort as a group with a count and its senders ("10 DMARC reports from Microsoft and Google"); never an id in a sentence.
  - A `<<<message N>>>` mark left in an answer, with two or three closing brackets, becomes the tag before the answer is stored.
- MA3 (S, the architect's) after MA2: the owner's two questions asked again on a sandbox (which e-mails need an answer; mark the rest as needing none), the result into the two workspace files, this plan deleted.

## What is not in the plan?
- Marking read, deleting, moving to another box, rules, a send without asking, a flow's assistant job (`workspace-ai-reading-tools.md`: mail in a job comes later).

---
name: pinegrap-ai-mail-state
description: Change kind mail_state: Pinegrap AI proposes an e-mail conversation's status and holder, one or many on one card; who may, a plain box, what stales it, the undo, no ids in sentences
---

## What can Pinegrap AI change on an e-mail conversation?
- Kind `mail_state` (`includes/workspace/ai_mail_kinds.php`), update only: `status` (open, waiting, closed) and `holder` (me, none, or the id of a member who may answer). "No answer needed" is status closed (`workflow/decisions-made-product-312.md`).
- Before, it could only read: asked to mark thirty notices, it sent the person to the E-mails screen.
- Scopes workspace:read and workspace:write. Claude keeps `PATCH /workspace/mail/conversations/{id}` (`mail-api.md`).

## Who may, and when is it asked?
- `ws_ai_mk_allowed()`: the person reads the conversation's channel and may answer there. Asked when it is proposed and again when it is applied, then `ws_mail_conversation_check()`; written by `ws_mail_conversation_set()` as the card's own selects write (`mail-status.md`).
- A plain box is refused, at both times, with a sentence naming the mailbox and "Support box" (`mail-support-box.md`).
- `list_mail` and `read_mail_conversation` mark each conversation they give (`ws_ai_seen_record()`); an id not given is refused, on a bulk card too (`ws_ai_mk_bulk_refusal()`).

## How are many proposed?
- One `propose_bulk_change`: scope `ids` only, one field, operation `set`, at most `WS_AI_MAIL_BULK_MAX` (200). Those that hold the value already are left out, so "Close 25 conversations" is what changes.
- The rows are "subject · sender · mailbox: Open → Closed" (one customer may write the same subject to two mailboxes); a single card has a "Mailbox" row (`change_mail_card.php`). Status and holder together are two cards; both can be applied.
- The card names the stand-in of a holder who is away, "Mehmet, standing in for Ayşe" (`ws_ai_mk_goes()`); a conversation the stand-in holds already is left out. One of the list that is refused is named in the refusal, and at Apply it fails alone.

## What if a conversation changed meanwhile?
- The field the change writes, and the newest mail that came in (`last_in_at`), are compared with the proposal. On a bulk card such a one is left as it is, and the card and the decision say how many ("2 conversations changed after this was proposed…"); a single card goes stale. A close stands where only an answer applied from the same message set it to waiting ("answer it and close it", `ws_change_mail_state_answered_here()`).

## How is it undone?
- For 7 days, whoever pressed Apply (`ws_agent_undo_always()`): other kinds have Undo only when they were applied at once. It is the one bulk change with an Undo.
- What each conversation had and was given is kept in `ws_ai_changes.snapshot` (`undo`: id => status, holder, status after, holder after) before the write, so a stand-in the holder went to (`mail-away.md`) is known. Undo gives the holder back even while away (`as_it_was`).
- One whose changed field was changed since (a person, or a new mail that opened it) stays as it is; the card and the decision count them. With none to put back, Undo is refused and the change stays applied.
- A leave for the job applies it at once, a bulk card included (`ws_talk_leave_may()`); an application's agent never applies the bulk card by itself.

## What do other readers see?
- The card's rows and name only for whoever reads the channel the conversation is kept in (`ws_ai_mk_sees()`, `ws_ai_mk_sample_for()`); a decision names it only there and in the person's own talk.
- No sentence holds a conversation's id: a refusal gives its reason alone, `ws_change_decision_name()` leaves the number out.

## Tests?
- `tests/workspace_ai_mail_kinds_test.php`, `tests/workspace_ai_mail_tools_test.php`.

Related: pinegrap-ai-workspace-writes-more.md, workspace-ai-reading-tools.md, agent-risk-tiers.md, ui/assistant-panel-cards-bulk-mcp.md

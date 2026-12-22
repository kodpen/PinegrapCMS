---
name: pinegrap-ai-claude-parity-steps-9
description: Step PP22 of the plan pinegrap-ai-claude-parity: the assistant drafts a Send feedback message as a card under its answer, and the person sends it to Kodpen
---

Plan: `pinegrap-ai-claude-parity.md`. Owner (2026-12-22): when Pinegrap AI cannot do a thing, the person can have it reported. Nothing is missing on api.kodpen.com: Send feedback's own call takes it.

## What does PP22 change?
- A tool `draft_feedback` (text, at most 2,000 characters) that puts a card under the answer. It sends nothing: the person's press sends, through the panel action `feedback_send` with its token and answers (`platform/send-feedback.md`). No second road to api.kodpen.com.
- When it is used: the person asks to report a fault or a wish; or a tool failed twice for a reason of the software, or the software lacks the thing asked: then the answer offers it in one sentence, and drafts it on a yes.
- Not for a missing permission or scope (the plan's rule says what is said then), a used-up allowance, Pinegrap AI out of reach, or a value the person typed wrong.
- What the draft holds: what was tried, what happened, the screen and the error as the panel worded it, first line "Pinegrap AI:" so Kodpen sees who wrote it. Never a customer's name, e-mail, phone, order, message text, page address, key or password; the tool's description says so, and the draft goes through the problem report's scan (`pg_problem_report_leaks()`) before the card is drawn, held by a test.
- At most one card an answer. The same fault is not offered again in the same talk after "Dismiss".
- Only in the person's own talk; in a channel the answer says where Send feedback is. Not offered where `pg_vendor_feedback_shown()` is false (private label, demo).
- Claude's half: the same card by a route, inside the person's talk with Claude only.
- Tests: no send without the press; the switch off sends no site; a text over the limit; private label; a second card refused. About 600 lines. It does not wait for PP21: each tool is a file of its own.

## How is PP22's card put together? (screen)
- Under the answer, as a proposal's card (`ui/assistant-panel-cards.md`): icon and title "Feedback to Kodpen"; the draft in a text area the person can change, with the live count of the Send feedback drawer; the switch "Include this site's address", off; the drawer's one meta line of what goes with it.
- Foot: "Send feedback" (fill), "Dismiss" (ghost, right). No reply address field: the drawer keeps that, and a quiet link "Add an e-mail for an answer" opens it with the text filled in.
- States: sent, one quiet line "Sent · 15:24"; refused, waiting or failed, the card stays with the text and `pg_vendor_feedback_message()`'s words in red; dismissed, "Dismissed".
- Its words are in the site's language files; at 390 px the foot wraps as the other cards do.

## What is not built?
- No send by the assistant itself, no automatic report: the problem report (`platform/problem-report-send.md`) stays the only thing sent without a press, by its own setting.

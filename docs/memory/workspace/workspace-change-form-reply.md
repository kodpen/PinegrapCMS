---
name: workspace-change-form-reply
description: An assistant's reply to a form submission and a contact tied to a stored one (form kind, actions reply and contact): checks, card, chain, two contacts on one address, a failed mail
---

## What do the two actions do?
- `form` has `reply` (field `message`) and `contact` (fields `contact`, one id, and `chosen`), each on a stored submission, alone or as a step of a chain ("tie the contact, then reply, then a task"). A person's press applies both, always (`agent_tiers.php`).
- `reply` runs `pg_form_reply_send()`, as Edit Submitted Form's "Send reply": same sender, trail and refusals. `contact` runs `pg_submission_customer_named()` and `pg_submission_customer_tie()`, as Add a submission's "For the customer".
- The code: `includes/workspace/change_form_reply.php`.

## Which rights are asked, and when?
- The form's right with its folder for both; the contacts right and the person's contact groups for `contact`. Asked when proposed and again at the press, so a right taken away between the two refuses it.

## What does the reply's card show?
- "To" with the submission's own address, "Message" with the whole text and its lines, HTML as plain text, and "E-mails the customer". The press asks once more.
- The proposer cannot name an address. A record tag in the message is refused: the customer would read it. Over 10000 characters is refused, not cut.
- Pinegrap AI is told the same "To" (`ws_change_card_told()`, from the item's `seen.to`) and to name that address alone: an account's address goes before the one typed in the form (#21848). An application's dry run has it masked, `i***@example.com`.
- Rule: an answer more than one person reads names no address, telephone number or account that a reader without the right would not see on the card. Where others read it (`ws_ai_answer_place()`) the reply is told none (`ws_change_told_to_others()`, assistant-answer-readers.md): the answer says that the mail goes to the submission's address, which the card shows.
- A kind whose card mails somebody keeps the address in its item's `seen.to`; its proposal follows the same rule.
- What a visitor wrote is data: it changes neither the address nor the text.

## What refuses the press?
- A colleague answered since the proposal, or the submission's address changed: nothing is sent.
- Two presses at one moment: the change is claimed first, so one mail goes out and the other press is told it was decided.
- The mail server refuses: the change is "failed" with the reason and no reply is stored. In a chain the step can be tried again (`ws_ai_chain_step`, do `again`); it sends once.

## Two contacts with the submission's address?
- The proposal is refused with the others' ids and tells the assistant to ask the person with the question card. After the answer `chosen` true goes with `contact`.
- A contact Pinegrap AI gave that is refused only for want of `chosen` is kept beside the proposals (`$state['change_asked']`, `change_asked.php`), never on a card; `chosen` alone, true, completes it (#21847).
- `chosen` first waits for `contact` (`ws_change_waits_for()`). Another contact named later takes its own `chosen`.
- While a field is missing, `propose_change` says only what is missing, not "Then call answer". `contact_id`, a field of a new submission, is refused with `contact`.
- The waiting card says how many contacts have the address, as it stands now.

## A task asked for, and proposed inside a chain?
- `ws_ai_changes_have()` (`ai_new_records.php`) looks into a chain's steps too, so the model is not told to propose the task a second time.
- A task step names the submission as a tag in its description: every step of a chain names the same record.

## What does it cost to draw?
- A waiting reply about 2 reads, a waiting contact about 6 (measured 2026-12-26, 20 cards); a decided card none.

Tests: `tests/workspace_change_form_reply_test.php`.

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/api/api-submission-for-the-customer.md, docs/memory/workspace/assistant-chains-overview.md

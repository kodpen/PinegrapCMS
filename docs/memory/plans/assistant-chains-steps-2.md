---
name: assistant-chains-steps-2
description: The assistant chains plan past the order: money steps in every area, what stays out, naming an earlier step's record, the choice at the press (CHN2a), steps CHN13 to CHN23
priority: 7
---

Plan: `plans/assistant-chains.md`. Read before a step: `workspace/assistant-chains-census.md` and its area file. Paths are under `pinegrap/includes/`, `ws/` is `workspace/`.

## What may a chain do in every area? (architect, 2026-12-26)
- Steps of a chain: issuing an invoice, its e-document, a refund, store credit, a paid mark, a payment received. The card shows each one's amount and who gets it.
- Where the screen asks a second question (the money pays another invoice), the card carries it as a tick of its own (CHN2a) and the step does not run without it.
- A step with no way back says so: an e-document is handed to the tax authority.
- A label's card says that the service may charge and the customer is mailed. A receipt's says that it marks the order paid and mails the buyer; it needs the cash right and a till.
- A booking's deposit goes back through its order's refund.

## What stays out?
- A deletion for good: a single card, as today. Deleting an invoice draft gets no kind.
- A receipt of direction `payment` gets no kind. A set-password link never reaches a channel. No function is made to mail a gift card.

## How does a step name a record made before it? (part of CHN2)
- Only within the same chain and only from an earlier step. It is resolved when that step has run, and checked again with the asker's rights right before its own run.
- The card reads "the invoice of step 2". If the earlier step did not run, the later one waits with that reason.

## CHN2a (M) after CHN2, before CHN3: a choice a person makes at the press?
- An action of a kind declares its choices: key, label, help sentence, when it shows. The card draws them. CHN2, CHN3 and the money steps stand on it; built in #21401.
- The press sends them to `ws_change_apply()` as an argument of their own, never a field of the proposal: no assistant, tier, leave, job, flow, "Apply all" or application sets one.
- Two forms: a switch that starts off and without which the change still runs (tell the people who reserved an event), and a tick without which the step does not run.
- What was chosen is kept with the decision and shown there, the count and no names. With several deciders: no switch, only the sentence.

## Steps?
- CHN13 (S) `free`: an account's statement as a PDF. `erp/ledger.php`, `erp/document.php`.

- CHN14 (M) `free`: an ERP account made from a contact, with its link, discount and price list; always asked. `ws/changes.php`, `erp/accounts.php`, `erp/price_lists.php`.

- CHN15 (M) `free`: a picture for a stored post or page. `ws/assist_record_new.php`, `ws/changes.php`.

- CHN16 (M) after CHN4: the invoice kind: a draft from words, issue, e-document, e-mail. `ws/changes.php`, a new `ws/` file for ERP kinds, `erp/invoice_manual.php`.

- CHN17 (S) after CHN8b: a quote accepted, rejected, open again, e-mailed. `ws/changes.php`, `erp/quotes.php`.

- CHN18 (M) after CHN16: a payment received against an invoice. The ERP kinds file, `erp/cash.php`.

- CHN19 (M) after CHN16: an overdue reminder to one account. CHN19b (S) after it and CHN9: the card of rows. Edges: `assistant-chains-reminder.md`. `erp/notify.php`, the ERP kinds file.

- CHN20 (M) after CHN5 and CHN8b: a return opened, its label. `ws/ai_store_kinds.php`, `fn/returns.php`.

- CHN21 (M) after CHN6 and CHN8b: the return invoice, a return's store credit. `ws/ai_store_kinds.php`, `erp/returns.php`.

- CHN22 (S) after CHN6b: a booking's chain that holds its order's refund; its link sent again. `ws/ai_agenda_kinds.php`, `fn/booking_link_again.php`.

- CHN23 (M) after CHN2: a submission's reply, a contact tied to a stored one. `ws/ai_agenda_kinds.php`, `fn/form_reply.php`, `fn/submission_customer.php`. A part of it waits for CHN6: a paid form's offline payment, through the same function.

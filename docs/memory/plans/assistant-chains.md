---
name: assistant-chains
description: Plan (owner 2026-12-26): an assistant prepares several jobs on a record as one card, one approval applies them in order and the talk gets the links and files; steps CHN1-CHN23
priority: 7
---

## What is asked?
- Owner (2026-12-26, in the architect's window): in a channel or the Ask the assistant window, told "faturasını kes, irsaliyesini kes, iptal et" for order xxx or the last order, the assistant "tüm işlemleri bizim için hazırlasın ve onay sorsun. onayladığımızda işlemler tamamlansın ve sohbete fatura yolu, irsaliye yolu ve/veya sipariş yoluyla ilgili dosyaları verebilsin"; and "benzer fonksiyon … başka site özelliklerinde de kurgulansın".
- It opens what `workspace/assistant-reach-census-order.md` left untaken: the ERP's and Paraşüt's documents, the label, Cancel's stock switch. His answer to poll 566 the same day: "İade, kredi ve ödendi işareti girsin; silme girmesin".

## What is a chain?
- Two to eight changes on one record and what hangs on it, proposed together, shown as one card, applied in the order shown by one press. Each step is an action of a kind in `ws_change_types()`: a chain adds no way to write.
- A chain always asks. No leave of a job, no "Apply all" of other cards and no flow applies it; a flow's assistant leaves it waiting for the person.
- The person who asked applies it, and must hold the right each step's own screen asks for.
- Each step is checked when proposed and again right before it runs. It stops at the first step that fails; what ran stays, the rest waits on the card with the reason.
- A step already done (the order has its invoice) counts as done and gives the record found: nothing is made twice.
- One step a request: a provider's slow answer meets no server limit, and the card shows each step as it ends.
- Nothing is undone as a whole. A step that has its own way back keeps it on its line; one that has none says so before the press.

## Schema (owner, poll 567: "Evet, eklensin")
- `ws_ai_changes.chain_id` INT UNSIGNED 0 with an index, `ws_ai_changes.chain_position` TINYINT UNSIGNED 0. An action's name fits the 10 characters of `ws_ai_changes.action`.

## What holds for every step?
- A step calls the function its screen calls, never a copy, so both refuse the same things in the same words.
- A new action is named in every place the `ship` action is named, has a test of its refusals, and is tier 3 when it issues a document, moves money or mails a customer (`workspace/agent-risk-tiers.md`).
- A reader without the kind's right sees a step's name on the card, no figure and no name.
- The same chain over `workspace.changes.propose`, for Claude and a model assistant.
- Card: `plans/assistant-chains-screen.md`; steps: `plans/assistant-chains-steps.md`, CHN2a and CHN13 on: `-steps-2.md`; chains by area: `plans/assistant-chains-list.md`.

## Which steps? (claim as `[plan:assistant-chains] CHN1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- CHN1 (S) `free`: the schema step, the readers of a chain.
- CHN2 (M) after CHN1: proposing, checking and applying a chain, stop and continue, the result lines. No card yet.
- CHN2a (M) after CHN2: a choice at the press.
- CHN3 (M) after CHN2a: the card in every assistant window and under a channel answer.
- CHN4 (M) after CHN2: the order's documents (invoice, e-document, delivery note, cancelling an invoice, return invoice).
- CHN5 (S) after CHN4: the shipping label and its tag, Cancel's stock switch, Paraşüt's older road.
- CHN6 (M) after CHN5: Mark as paid, store credit. CHN6b (S) after it: the provider's refund. Deleting an order stays off.
- CHN7 (S) after CHN3 and CHN4: the documents' PDFs in the result.
- CHN8a (S): the census of other areas.
- CHN8b (S) after CHN4: the chains of a return and of a quote.
- CHN9 (M) after CHN5: one job for many orders, as a card of rows.
- CHN10 (S) after CHN4: the routes an application lacks.
- CHN12 (S) the close-out, the architect's.

CHN4 to CHN6b and CHN9 change the order kind's files: one at a time lands.

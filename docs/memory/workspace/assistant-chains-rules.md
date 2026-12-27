---
name: assistant-chains-rules
description: The rules of an assistant's chain of changes: what the owner asked, what a chain is, what every new action of a chain keeps, what a chain may do with money, what stays out
---

## What did the owner ask?
- Owner (2026-12-26): told "faturasını kes, irsaliyesini kes, iptal et" for an order, the assistant "tüm işlemleri bizim için hazırlasın ve onay sorsun. onayladığımızda işlemler tamamlansın ve sohbete fatura yolu, irsaliye yolu ve/veya sipariş yoluyla ilgili dosyaları verebilsin", and "benzer fonksiyon … başka site özelliklerinde de kurgulansın".
- Owner (2026-12-26, poll 566): "İade, kredi ve ödendi işareti girsin; silme girmesin". A chain's two columns: `workflow/decisions-made-schema-126.md`.

## What is a chain?
- Two to eight changes on one record and what hangs on it, proposed together, shown as one card, applied in the order shown by one press. Each step is an action of a kind in `ws_change_types()`: a chain adds no way to write.
- A chain always asks: no leave of a job, no "Apply all" of other cards and no flow applies it; a flow's assistant leaves it waiting for the person. The person who asked applies it and holds the right each step's own screen asks for.
- Each step is checked when proposed and again right before it runs. It stops at the first step that fails; what ran stays, the rest waits on the card with the reason. A step already done counts as done and gives the record found: nothing is made twice.
- One step a request, so a provider's slow answer meets no server limit. Nothing is undone as a whole: a step with its own way back keeps it on its line, one with none says so before the press.
- As built: `assistant-chain-apply.md`, `assistant-chain-rows.md`, `assistant-chain-card.md`, `assistant-chain-card-look.md`.

## What does a new action of a chain keep?
- It calls the function its screen calls, never a copy, so both refuse the same things in the same words.
- It is named in every place the `ship` action is named, has a test of its refusals, and is tier 3 when it issues a document, moves money or mails a customer (`agent-risk-tiers.md`).
- A reader without the kind's right sees the step's name on the card, no figure and no name.
- The same chain goes over `workspace.changes.propose`, for Claude and a model assistant.
- Before a step is cut for an area its census file is read (`assistant-chains-census.md`). A line that needs a kind with no screen function to call, or a decision that is the owner's (money leaving, a deletion, a record no kind reaches), is named to the architect, not built.

## What may a chain do with money?
- Architect (2026-12-26): issuing an invoice, its e-document, a refund, store credit, a paid mark and a payment received are steps of a chain. The card shows each one's amount and who gets it; a chain that moves money opens the danger confirm first.
- Where the screen asks a second question (the money pays another invoice), the card carries it as a tick of its own and the step does not run without it (`workspace-change-choices.md`).
- A refund is never applied without a press; an unclear answer of the payment provider stops the chain and says the money may have gone. A booking's deposit goes back through its order's refund.

## What stays out?
- A deletion for good stays a single card. Deleting an order and deleting an invoice draft get no action.
- A receipt of direction `payment` gets no kind. A set-password link never reaches a channel. No function is made to mail a gift card.
- No saved commands and no table for them: a person tells the assistant "when I say close the order, invoice it and print the label", and the assistant's memory keeps it as any other line.

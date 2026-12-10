---
name: panel-ask-assistant
description: Plan (owner 2026-12-10), not given out before the launch: "Ask the assistant" on every panel screen, a drawer that asks Pinegrap AI or Claude about the screen's record or list; steps PA1-PA4
priority: 6
---

## What is asked?
- Owner (2026-12-10, said to the architect directly, `workflow/decisions-made-product-201.md`): "Her panel ekranında soru yu lansman sonrasına bırakalım. ama plan yazılsın."
- **Not given out before the launch** (`workflow/after-launch-roadmap.md`): `tools/free_work.php` may list its steps; a coordinator gives none out until the owner opens it.

## What is there already?
- The dashboard's Assistant card has "Chat with an assistant" (`ui/dashboard-v2-ai-card.md`): a first line sent with the Workspace's own `ws_send` into a channel the assistant may be asked in, answers read through `ws_sync`. No list, store or tool of its own.
- A record is named to an assistant by its tag (`<#order:N>`, the kinds of `ws_ref_types()`), and read with `read_record`; figures with `read_report` once the plan `agent-reach` AR2 has landed.
- Missing: the box is on the dashboard only, and it knows nothing of the screen the person stands on.
- No schema. A step that finds it needs a table or a column stops and asks the architect.

## Which steps?
Each waits for the one before it; the plan waits for the plan `agent-reach`.

- PA1 (M) The drawer and its button on every panel screen.

- PA2 (M) A record screen names its record.

- PA3 (M) A list or report screen names what it shows.

- PA4 (S) Who may ask, what is said before sending, the memory.

## What does PA1 change? (screen)
- The panel's top bar gains an icon button "Ask the assistant" (shown under the dashboard card's gate, `pg_dashboard_workspace_rights()`, and only while an assistant can be asked). It opens the panel's drawer (Design examples, the drawer) titled "Ask the assistant": the assistant picker when there are several, the talk, the field with its send button, and the note that names the channel the talk is kept in.
- The chat of `assets/js/pg_dash_cards_assistant.js` moves into a module both the card and the drawer use; the card's behaviour does not change (its tests stay green). The drawer keeps its talk across screens as the card does after a reload (`ui/dashboard-v2-ai-chat-keep.md`).

## What does PA2 change?
- A screen that shows one record says so with `pg_panel_ask_subject($kind, $id)`: View Order, Edit Product, Edit Page, the customer's screen, a form's submission, an ERP document. The drawer shows the subject as a chip above the field ("About: Order 1042", removable); the first line carries the record's tag, so the assistant reads it under the asker's rights.
- A kind that is not a record kind of the Workspace gets no chip: nothing of the screen's HTML is ever sent.

## What does PA3 change?
- A list or report screen names itself and its filters or period in words (`pg_panel_ask_view()`): "Orders · Unpaid · this month". The chip reads "About: this list"; the line tells the assistant the screen and the filters, and it reads through `search_records` and `read_report`.

## What does PA4 change?
- The per-person waiting limit and the channel's switches apply as in the card. Before the first question on a site the drawer says once: "Your question and the record it names go to the assistant's model. The talk is kept in #channel; everybody who reads it sees it."
- The agent guide's panel topic names the drawer; memory: a file `ui/panel-ask-drawer.md`.

## What waits for the owner?
- The word that opens the plan after the launch.

## What is not built?
- An assistant that acts on the screen (fills a form, presses a button), and work it starts by itself: kept out by the owner (`workflow/decisions-made-product-201.md`). A change is proposed as a card, as today.

## Close-out
- The architect deletes this file once the steps have landed and checks `ui/panel-ask-drawer.md` and `ui/dashboard-v2-ai-card.md` against them.

---
name: sale-flags-ask-a-person
description: Putting a product on sale and switching an offer are asked of a person when an assistant does it, and can be undone for 7 days: the key asks, who reads it, the card, its Undo
---

## Who puts a product on sale or switches an offer when an assistant proposes it?
- A person. Owner (2026-12-26): putting a product on sale or taking it off, and switching an offer on or off, is asked of a person every time when an assistant does it, unless a person allowed it for good (`assistant-standing-leave.md`).
- A person's own press on the product's or the offer's screen, and a flow's change box whose record a person typed or the run's own event gave, are not asked again. An ordinary application's key works as before.

## Where does the rule stand?
- In the catalogue: a kind of `ws_change_types()` names its fields under `asks` (product, product_group and variant_set `enabled`, offer `status`; a new product's `enabled`). The tier stays 2: "asks" and "cannot be undone" are two answers.
- One answer, `ws_change_asks_always()`, for a row `ws_change_row_asks_always()` (`agent_tiers.php`): one such field makes the whole change ask, a bulk change too; what cannot be read asks. A new way to apply a change reads it, never a list of its own.
- `ws_change_apply()` refuses a change nobody pressed for (`$by_app` given) when it asks, so a row that waited, or a job already running, asks as well.
- A flow's change box: next question.
- The Site API: `api_sale_flag_stop()` (`includes/api/sale_flag_gate.php`) answers 403 to an assistant's key (`ws_api_is_assistant()`: the application is one of `ws_assistants()`, or Claude's) that sends the field; a new offer is sent switched off.

## When does a flow's change box ask?
- When an application's agent started the run (`agent` in the run's context, `ws_flow_run_by_agent()`; a run an application started without the mark counts as an agent's), or when its record number is not known to come from a person or the event: `ws_flow_change_id_known()` (`flow_agent_box.php`) walks back through the boxes.
- An AI, agent or assistant box, an outside answer, a table's cell, a variable, a task's own field and any new kind of box are not known, so they ask; a kind that only hands numbers on is named in its register.
- `ws_step_person_check()` (`steps.php`) then sends it the way of a role-3 member's box: the flow's owner approves in the box's, else the run's channel. With no channel it fails with the reason and writes nothing; Publish says so too. The number asked about is kept with the step and is the one written.
- A scheduled action has nobody to ask: a run an agent started does not start one that makes such a change.

## What does the card say?
- "Allow" (filled) and "No", from `ws_change_asks_words()`, on this change alone: "Apply all" and "Approve all" leave it out. "Writes the new values to this record. You can undo it for 7 days." A bulk change has no Undo and says nothing of it: the field is switched back (`assistant-card-way-back.md`).
- "Is there a standing permission" is asked in `ws_change_standing_permission()`; the kinds that may ever have one are `ws_change_standing_kinds()`: product `enabled`, offer `status`. How one is given and when it holds: `assistant-standing-leave.md`.

## Why does this card have Undo after a person pressed Allow?
- `ws_agent_undo_asked()` opens it for an update of those two kinds, for 7 days, with the right read again. So has a change of a product's alt texts alone (`assistant-picture-texts.md`); any other change a person applied has none. No Undo for a bulk change, a new record, a product group (it writes its products too), or with a field of tier 3 beside it.

Test: `tests/sale_flags_ask_test.php`. Related: `agent-risk-tiers.md`, `assistant-asking-cards.md`

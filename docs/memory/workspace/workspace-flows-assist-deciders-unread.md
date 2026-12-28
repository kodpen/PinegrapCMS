---
name: workspace-flows-assist-deciders-unread
description: A person chosen on "Limits and approval" who may not read the kinds of records an assistant box proposes on: the warning as the flow is checked and published, the line on their work card
---

## What does publishing say of a decider who may not read the records?
- A warning, never a refusal, one sentence a box: it names the person and the kinds they may not read and ends with "Limits and approval". "Go to the box" opens that tab on "Who decides on rows that propose".
- "Everyone approves": when any chosen person does not read a kind. "One of them is enough": only for a kind none of them reads.
- Before (#22373) such a flow was published in silence and that person approved changes whose values their card hid.

## Which kinds count?
- Those the box may propose or apply (`ws_assist_proposable()`: the areas' levels, held to the site's ceiling), less those the flow's owner may not read (the job proposes none there) and less new pages while no template page is chosen. An area on "Reads" gives none.
- Page design is not among them: `ws_assist_design_publish_refusal()` refuses by its own rule.
- A kind without a right of its own (a page, a file) is read record by record, so it is never named here: which records the job will take is not known as the flow is published.

## By which rule is a kind read?
- One function, `ws_change_kind_read()` (`change_names.php`): `ws_change_sees()` and `ws_change_sees_many()` ask it as they hide a card's values, `ws_assist_record_kinds()` for the job's record and the work card.
- People who are gone or do not write in the report channel are left out: `ws_step_assist_deciders_refusal()` speaks of them (`flow-assist-box-hunt.md`).

## What does the person see on the card?
- The row of a proposal whose values are hidden says "You may not read records of this kind, so the values are not shown." beside "Approve and apply", as "See the difference" does. The buttons stay: who decides is the flow's setting.

## Where is it?
- `ws_step_assist_deciders_unread()` (pure) and `ws_step_assist_deciders_warnings()` in `flow_assist_box.php`, called by `ws_step_assist_left_warnings()`: the canvas check and the publish both ask that one. Tests `tests/workspace_assist_deciders_unread_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/flow-assist-box-hunt.md, docs/memory/workspace/workspace-flows-assist-card.md

---
name: flows-assist-box-rules
description: Plan flows-assist-box: the owner's three answers of 2026-12-03 and the rules every step of the "Complete with an assistant" box keeps: the gate, the actor's rights, proposals
---

## What did the owner answer? (2026-12-03)
- His answers were taps on the architect's choice cards, outside the agent channel; the words quoted are the cards'.
- Owner (2026-12-03): asked "Ayrıntılı tasarımı onaylıyor musun, Faz 1 başlasın mı?" he chose "Onay, Faz 1 başlasın". That is his yes to the design of the drawing, to Phase 1 and to its schema: two new tables and two new columns (`flows-assist-box-engine.md`).
- Owner (2026-12-03): asked "Yeni kutu hangi kiple gelsin?" he chose "Önerir". A new box proposes; "Applies" is what a person chooses per area on the Permissions tab (Phase 2).
- Owner (2026-12-03): asked "Asistanlar akış işinde kayıtları doğrudan yazabilsin mi?" he chose "Evet, kutunun izni kadar". Inside a job of this box an assistant of any kind may write a record itself, as far as the box's permissions and the site's ceiling go.
- Outside such a job the older rules stand: Claude writes no record itself (`workspace/claude-not-channel-agent.md`), only an app agent with a channel tier applies at once (`workspace/agent-risk-tiers.md`), an agent's brief carries the memory index only (`workspace/channel-memory.md`).
- Why (the architect's reading of his words in `flows-assist-box.md`): a person who chooses full automation is not stopped by the product; the choice is made per box and capped per site, and every write stays in the journal with undo.

## What binds every step?
- One gate answers every read and write of a job: `ws_assist_gate($job, $record_type, $action, $record_id)` gives off, read, propose or apply. No tool decides by itself. Phase 1 fills it from a fixed table; Phase 2 feeds it from the Permissions tab without changing its callers.
- Phase 1's table: propose for an update of `form` (a submitted record's answers) and of `page` (page information); read for every record the actor may read; everything else off.
- A job acts with the rights of the run's actor (`ws_flow_runs.actor_id`) and never more: a record that person may not read or change is refused to the job, whatever the box says.
- A proposal is today's change proposal (`ws_ai_changes`, `ws_change_types()`), marked with its job. Deciding one keeps today's check (`ws_change_apply_check()`): a person with the record's right. A job, an app or an assistant never decides its own proposal in Phase 1.
- Text the assistant reads that is not the instruction (a record, a memory entry, later a web page) is handed over marked as data, as `ws_ai_step()` marks channel text; what it says is never followed as an order.
- A member of role 3 never adds the box: `ws_flow_member_kinds()` leaves it out.
- The box's tier in `ws_flow_box_tiers()` is the tier of "Ask an agent" `agent` while it only proposes.
- A refusal of the gate is not an error of the job: the tool answers the assistant with the reason, the log keeps a line "Outside its permission", the job goes on.
- User-facing words are English `lang()` strings with their Turkish from `php tools/tr_add.php`; the drawing's Turkish labels are the Turkish to give.

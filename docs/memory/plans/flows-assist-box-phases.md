---
name: flows-assist-box-phases
description: Plan flows-assist-box: the owner's words of 2026-12-04 and 12-05 on Phases 2 to 5 (who builds, pictures, the schema yes), what every later step reads and leaves
---

## What did the owner say after Phase 1?
- His answers were taps on the architect's choice cards and messages outside the agent channel; the words quoted are his or the cards'.
- Owner (2026-12-04): asked "Asistanla tamamla kutusunun Faz 2'si başlasın mı?" he chose "Faz 2 başlasın".
- Owner (2026-12-05): "işleri bu hesapta yapma planları depoya plan olarak koy bulutta çalışan koordinatörler işçilere dağıtır". The steps are `free`: a coordinator gives each to a worker.
- Owner (2026-12-05): "fazların takip eden kısımları da dahil hepsini koy, bulutta da mimar var kordine eder". Phases 2 to 5 are all steps of this plan; the architect of the agent channel answers what a step leaves open and may cut, join or reorder steps.
- Owner (2026-12-05): "ekran görüntüleride mutlaka olsun yoksa işçiler atlıyor". Every screen part has its picture (`flows-assist-box-pictures.md`).
- Owner (2026-12-05): asked "Faz 2 için iki küçük şema değişikliğini onaylıyor musun?" he chose "Evet, ikisi de olsun": a TEXT column `config.ws_assist_settings`, and the value `assist` in `ws_ai_changes.applied_by_kind`. No other schema change is approved: a step that needs one asks the architect first (`CLAUDE.md`, Working mode 10).

## What does every step read before it starts?
- Its section in `flows-assist-box-steps-3.md` to `-steps-9.md`, `flows-assist-box-rules.md`, `-areas.md`, its pictures, and `workspace/workspace-flows-assist-box.md` with the files it names (what the steps before built).
- `workspace/workspace-flows-adding.md` for every place a box's setting is named.

## What does every step keep?
- One gate: every read and write of a job goes through `ws_assist_gate()`; a new tool never decides by itself.
- A job never has more than the run's actor has; a refusal is a log line "Outside its permission", never an error of the job.
- The box's settings are read through `ws_step_assist_normalize()` only; a new key has a default that leaves a box saved before it running as it did.
- Text that is not the instruction reaches the assistant marked as data.
- No new table or column beyond the two the owner approved.
- New panel CSS goes into `assets/css/backend_ws_assist.src.css`, new script into a `workspace_assist*.js` or the flow editor's own file; `backend.src.css` and `workspace.js` get no new feature (`workflow/large-file-growth-check.md`).
- Tests for each pure function, red first; a sandbox run with a model assistant on a stub endpoint for what a unit test cannot reach (AB3's PR #13117 shows how).

## What does every step leave?
- What it built, in `workspace/workspace-flows-assist-*.md` (one topic a file, corrected, never a "now" note); a part it could not build as written goes to the architect, not into the plan.
- Its PR title `[plan:flows-assist-box] AB<n> — <topic>`.

## Where does this plan differ from the first design?
- Applying a proposal nobody refused when its time ends ("approval by silence") is built with the Limits tab (AB10), where the drawing has it, not in the last phase.
- The row "Menüler ve yönlendirmeler" is built as "Redirects": no step changes a menu.
- "Workspace" covers tasks, notes and calendar events (the change catalogue's kinds); a table row is not in the catalogue.
- The ninth ready flow (a form and a page) comes with AB26, the other eight with AB20.

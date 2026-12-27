---
name: site-keeper-actor
description: A keeper's duty is a flow with one start box and one assistant box; who acts in its runs, and what the code would need for an actor that is no user (read, not tried)
---

## What is a duty?
- Architect (2026-12-27): a flow marked as the keeper's, with one start box and one assistant box. It is listed and changed on the keeper's screen alone, never among a person's flows, so no edit goes around the permission.
- Architect (2026-12-27): events and single wakes sit in the wakes table and start the same flow, as a flow has one start box (`two_triggers`).
- Why a flow: run, wait, settling, journal, Undo, gate and counters served it unchanged (`site-keeper-proofs.md`); a record of its own would need a second engine.

## Who acts?
- Architect (2026-12-27): an actor of its own whose rights are the stored permission and nothing else, preferably no user at all: nothing to sign in, to mail or to count in a licence.

## Can the code do without a row among the users?
- Read in the code on 2026-12-27, not tried; the sizes are estimates. Yes, it looks possible: past the loading, rights travel as an array (`ws_viewer()`), and two functions load it by id.

## Where is a person loaded by id?
- The run and its boxes: `ws_change_viewer_for_id()`, from `ws_flow_runs.actor_id` (12 calls in `flow_runs.php`, the others in `scheduled.php`, `steps.php`, `changes.php` and two assist files). It needs one branch that answers the keeper's array. About 40 lines with the array's builder.
- The gate, the tools and the requests: `ws_ai_viewer()` (and `ws_ai_viewers()` for a list), 35 calls. The same branch, about 20 lines. `pg_load_user_row()` is also called directly in `assist_making.php` and `assist_picture.php`: about 10.
- The start: `ws_flow_anchor_start()` wants the flow's owner to be the viewer, and `ws_scheduled_execute()` loads `created_by`. A marked flow needs its own condition in both: about 40.
- Rights read by id beside the array: `pg_folder_edit_access()` takes id and role, a channel is posted in by membership. The keeper's array carries a manager's role for the first and needs a rule for the second (its report channel alone): about 40.
- Names: the journal's `decided_by`, the card and the run view read `ws_people()` and `ws_person_name()`; for the keeper they answer "Site keeper": about 30.
- A record's history: a run of `job.php` is written as the job's, with no person (`pg_audit_actor()`), so "Site keeper" there is a source of its own: about 30.

## What is the hard part?
- Architect (2026-12-27): the id is a number no user can have, in one constant, and no column is added: `ws_flows.owner_id` with it is the mark of a duty. 0 stays "nobody", and a place that was forgotten finds no user row and refuses. The actor is a step of its own (SK1b).
- No query joins `user` on the actor with an INNER JOIN (searched by pattern on 2026-12-27). What goes wrong instead: the keeper reads as an owner who left, so its flow is offered for taking over (`gone_flows.php`, `flow_takeover.php`); it is not on the team, so no notice of a failed run goes out (`ws_is_team_member()`); as a channel's member it would be deleted (`channel_gone.php`); rights and names read by id come back empty (`ws_change_person()`, `ws_rights_for_ids()`).
- In all about 200 to 250 lines with the tests, near the size of an account row of its own, which would need a mark in the user table and a place left out of every list of people.

Related: docs/memory/workspace/site-keeper-proofs.md, docs/memory/workspace/workspace-flows-assist-rules.md

---
name: site-keeper-actor
description: Who acts in the Site keeper's runs: a number no account can have (PG_SITE_KEEPER_ID), what loads it, where it is nobody, whom a failure is told to, the closed list of a job's tools outside the gate
---

## What is a duty?
- Architect (2026-12-27): a flow marked as the keeper's, with one start box and one assistant box. It is listed and changed on the keeper's screen alone, never among a person's flows, so no edit goes around the permission.
- The mark is its owner: `ws_flows.owner_id` is `PG_SITE_KEEPER_ID`. No column was added.
- Architect (2026-12-27): a flow has one start box (`two_triggers`); a duty's further wakes are more hidden rows of the same flow (`site-keeper-wakes.md`), and the wakes table holds single wakes alone.

## Who acts?
- Architect (2026-12-27): an actor of its own whose rights are the stored permission and nothing else, no row of the user table.
- `PG_SITE_KEEPER_ID` (`includes/fn/site_keeper_number.php`, required by every file that asks for it), the figure in that line alone (a test looks for it). One below `WS_POLL_NOBODY`, which stands for nobody in anonymous polls; no third mark of that kind stands beside user ids (searched 2026-12-27). 0 stays "nobody".
- `ws_change_viewer_for_id()` and `ws_ai_viewer()` answer it with `ws_site_keeper_viewer()` (`site_keeper_actor.php`), and only while the record is living, set up, holds a permission and names who allowed it. The record is read each time: a pause ends the next step.
- It holds role 2, as folders are asked by role, and never the site's settings, people or design reviews. What narrows it is the gate, not the role.

## What stands between that role and the site?
- `ws_assist_gate()`. A tool of a job that does not ask it is named with its reason in `site_keeper_actor_test_outside_gate()` (`tests/site_keeper_actor_test.php`); a new one that is not named there fails the test.
- The list reads the job's own runner. What an outside agent reaches over the API with a job's token is not in it (`workspace-flows-assist-job-scope.md`); that is closed before an outside agent is the keeper. For SK15: a job's read then runs as what both the job's person and the application's owner may read, and the keeper as that person needs a line of its own there.

## Can an account come to that number?
- No: `pg_user_insert()`, the only place that makes one, ends before it, and `pg_user_number_found()` leaves the reserved numbers out. Before, one anonymous vote on a site that kept no highest number would have numbered the next account past two billion.
- An account that has it all the same (a database from elsewhere): the keeper cannot be set up and System Status shows "Site Keeper".

## Where is it nobody?
- Whatever reads the user table: signing in, keys, tokens, sessions, team, channel membership. A mail conversation cannot be given to it (`ws_mail_conversation_check()`), the one place that hands an id from a request to a loader.

## Which traps does an actor without a row meet?
- An owner with no row reads as one who left: its flow would be offered for taking over. `ws_flow_owners_gone()` and `ws_flows_gone_rows()` leave it out.
- Its role is never read from the user table: `ws_step_post_box_viewer()` and `ws_change_person()` answer role 2 for it, and a new read of a role by id asks `pg_user_id_is_keeper()` first.
- Names: `ws_people()` and `ws_account_username()` say "Site keeper"; a record's history too, as a scheduled job's line with that username and no account (`pg_audit_job_name()`).

## Whom is a failure told to?
- `ws_site_keeper_told()`: who allowed the keeper, while they are on the team with an open account, else the administrators; in the inbox, failures only. The mail comes with the step of the reports.

Related: docs/memory/workspace/site-keeper-row.md, docs/memory/workspace/site-keeper-proofs.md, docs/memory/workspace/workspace-flows-assist-rules.md

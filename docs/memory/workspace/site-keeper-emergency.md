---
name: site-keeper-emergency
description: The Site keeper's emergency step: the maintenance page on when the integrity alert is raised, allowed by a person; when it acts, when it rests, the mail, the one exception to person_only
---

## What is it?
- A switch under "Emergency steps" of the Permission step (`ws_keeper_emergency_steps()`, `includes/workspace/site_keeper_emergency.php`), off until an administrator turns it on. One step: the `integrity` alert turns the maintenance page on (`change-kind-maintenance-page.md`).
- The site takes it itself as the alert is raised: `pg_ops_alerts_check_integrity()` calls `pg_ops_alert_emergency()`. No assistant is asked and no tokens are used.
- No other alert starts it: what a visitor or a quiet day can bring about never closes a site. Whether `security_finding` may is an open question of the architect.
- It closes only. It never opens the site, loosens a guard or deletes.

## Where is it allowed?
- `emergency` in the plan, a list of alert codes, there only when one is allowed. An assistant's plan cannot bring it (`ws_keeper_permission_propose()` takes what is allowed); the browser sends `emergency:integrity` among `on`, and it needs a report address and a channel.
- On the keeper's screen its switch stands under "Permission": off takes it out of the permission, on ends its rest. Not allowed, it is turned on at the Permission step alone.

## What has to hold for it to act?
- `ws_keeper_emergency_held()`: the keeper is set up, allowed and not paused; the step is allowed; address and channel are there; the site is open; the step does not rest. Then the files are read again, past the hour's kept answer (`pg_integrity_look_again()`).
- In the trial week, or while `WS_SITE_KEEPER_ALONE` is false, it puts up a card and closes nothing; a waiting card is not doubled. Quiet hours do not hold it.
- An alert is raised once in 24 hours, so a step turned on after today's alert acts at the next one. With operations alerts off nothing starts it; the screen says so.

## When does it rest?
- After a person's Undo of its last closing, and after the mode was turned off or set anew by hand (the mark of the closing is no longer the mode's). Worked out from the keeper's newest closing in `ws_ai_changes`; `ws_site_keeper_emergency` in `config_text` holds the change after which it was turned on again.
- The screen and the summary say that it rests and why. A dismissed card does not make it rest.

## Who passes "only a person applies this change"?
- `ws_mp_emergency_writes()` is the one exception: this kind, the keeper's own card with no job, by `assist`, while `ws_keeper_emergency()` names that very change as at work. A test counts its callers.
- Its card is decided by an administrator who reads the channel (`ws_mp_keeper_decides()`), written in that person's name.

## Does an update of the software close the site?
- No: while files are written and until the database is upgraded the check raises nothing (`platform/integrity-beta-build-update.md`). Tried on a sandbox (2026-12-28): during the writing, after a new build's tree, during a repair and after it, no alert.
- A replacement that died half way counts as changed files after 900 s, and so does a tree taken from a build that is not the one installed: both raise the alert, and an allowed step closes the site.

Related: docs/memory/workspace/change-kind-maintenance-page.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-alone.md

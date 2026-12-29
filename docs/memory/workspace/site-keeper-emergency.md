---
name: site-keeper-emergency
description: The Site keeper's emergency step: the maintenance page on when the integrity alert is raised, allowed by a person; when it acts, when it rests, the mail, the one exception to person_only
---

## What is it?
- A switch under "Emergency steps" of the Permission step (`ws_keeper_emergency_steps()`, `includes/workspace/site_keeper_emergency.php`), off until an administrator turns it on. One step: the `integrity` alert turns the maintenance page on (`change-kind-maintenance-page.md`).
- The site takes it itself after the alert: `pg_ops_alerts_check_integrity()` calls `pg_ops_alert_emergency()`. No assistant is asked and no tokens are used.
- No other alert starts it: what a visitor or a quiet day can bring about never closes a site. Whether `security_finding` may is an open question of the architect.
- It closes only. It never opens the site, loosens a guard or deletes.

## Where is it allowed?
- `emergency` in the plan, a list of alert codes, there only when one is allowed. An assistant's plan cannot bring it (`ws_keeper_permission_propose()` takes what is allowed); the browser sends `emergency:integrity` among `on`, and it needs a report address and a channel.
- On the keeper's screen its switch stands under "Permission": off takes it out of the permission, on ends its rest. Not allowed, it is turned on at the Permission step alone.

## What has to hold for it to act?
- `ws_keeper_emergency_held()`: the keeper is set up, allowed and not paused; the step is allowed; address and channel are there; the site is open; the step does not rest. Then `pg_ops_integrity_sure()` says whether the files are at rest and still differ.
- In the trial week, or while `ws_keeper_acts_alone()` is false (the switch, and the yes given while it was on), it puts up a card and closes nothing; a waiting card is not doubled. Quiet hours do not hold it.
- An alert is raised once in 24 hours, so a step turned on after today's alert acts at the next one. With operations alerts off nothing starts it; the screen says so.

## When does it rest?
- After a person's Undo of its last closing, and after the mode was turned off or set anew by hand (the mark of the closing is no longer the mode's). Worked out from the keeper's newest closing in `ws_ai_changes`; `ws_site_keeper_emergency` in `config_text` holds the change after which it was turned on again.
- The screen and the summary say that it rests and why. A dismissed card does not make it rest.

## Who passes "only a person applies this change"?
- `ws_mp_emergency_writes()` is the one exception: this kind, the keeper's own card with no job, by `assist`, while `ws_keeper_emergency()` names that very change as at work. A test counts its callers.
- Its card is decided by an administrator who reads the channel (`ws_mp_keeper_decides()`), written in that person's name.

## Why does it wait after the alert?
- Half a copy matches no build, so a copy by hand, FTP or git raises the alert while it runs. The step waits until no file of the software was written for `PG_OPS_EMERGENCY_REST` (10 minutes; `pg_integrity_last_written()`, by change time) and no update or database upgrade is open. A known build ends it.
- A list that may be of an older build (`older_list`, GitHub silent) closes nothing: it waits too. After `PG_OPS_EMERGENCY_WAIT_MAX` (2 hours) it puts up a card instead of closing.
- The alert goes out once a day, so the waiting step is kept as `emergency` in `ops_alerts_state.json` and tried at each pass.

## Which ordinary acts close the site (tried 2026-12-29)?
- None closed it: an update from the panel; a slow copy of a published build; a git deploy of a commit of `development` or `main`. The last two raise the alert if checked meanwhile.
- These do, once written: a file changed by hand, a copy that broke off, a deploy of the site's own branch or of an untagged build.

Related: docs/memory/workspace/change-kind-maintenance-page.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-alone.md

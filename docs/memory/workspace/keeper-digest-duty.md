---
name: keeper-digest-duty
description: The Site keeper's ready duty "Daily digest": when the keeper holds the day's digest and the setting's own run waits, how one digest a day is kept on a day of change, what the digest says of the keeper
---

## Who writes the day's digest?
- A site with no keeper: the writer of the "Daily digest" setting, as before (`workspace-daily-digest-setting.md`).
- While the keeper acts and its permission holds the ready duty `daily_digest`, able to run and waking every day, the keeper does. The setting's own run is not queued then, for Pinegrap AI, a model assistant and Claude alike.
- The question is asked where a digest is queued, after the cheap checks (on, hour, not written today), and never on a page view.

## What happens when the keeper is paused, ended or loses the duty?
- Nothing is stored about who holds the digest: it is read from the keeper's record each time, so the setting's own run is back at its next tick.
- Never two: both sides look for today's digest under the digest's own lock before they write. Never none: whoever holds it at the tick writes when none is there.

## Where does the keeper's digest go?
- Into the digest's channel, with a request row marked like the site's own digest. The dashboard's Assistant card, "written today" and the change of hands read that row; no reader was given a query of its own.

Related: docs/memory/workspace/site-keeper-duties.md, docs/memory/plans/site-keeper-digest.md

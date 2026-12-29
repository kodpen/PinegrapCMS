---
name: keeper-digest-duty
description: The Site keeper's ready duty "Daily digest": whose the day's digest is, a missed day, the subjects it leaves out and names, its own part and who may not read it
---

## Who writes the day's digest?
- A site with no keeper: the writer of the "Daily digest" setting, as before (`workspace-daily-digest-setting.md`).
- A keeper whose permission holds the ready duty `daily_digest`: the keeper, from midnight until an hour after the duty's time (`WS_KEEPER_DIGEST_WAIT`). The setting's own run is not queued then, for Pinegrap AI, a model assistant and Claude alike (`ws_keeper_digest_holds()`, `site_keeper_digest.php`).
- The digest setting still says whether there is a digest, its subjects and its channel. With the setting off the duty writes none.
- Nothing is stored about who holds the day: it is read from the keeper's record and today's job of the duty each time.

## What happens on a day the keeper does not write it?
- Architect (2026-12-27): the day gets the site's own digest, which says so in one line: "The Site keeper did not write today's digest."
- That is a failed or stopped job, a paused keeper, a day the duty does not wake (weekly, workdays), or a permission that covers none of the subjects. The setting's own run is back at its next tick.
- A keeper allowed after today's time misses nothing: the line is not written on that day.
- Never two: the post looks for today's digest under the digest's own lock (`ws_digest_queue_once()`).

## Which subjects does it write of?
- Architect (2026-12-27): the subjects its permission does not cover are left out, and the digest names them ("Not covered, as the Site keeper may not read it: …").
- The site gathers the sheet with what the duty may read (`sheet_types` of the asker), not with the role of the setting's writer. The records under "Never touch" are taken off it.
- An empty sheet asks no assistant: the site writes the line about the left-out subjects and the keeper's part by itself, or marks the day quiet when there is neither.

## What does it say of the keeper's own work?
- Architect (2026-12-27): the duty's name, with the keeper's reason behind the link to its card. No count and no text of the card. Did, could not finish, waits for a person; the last seven days at most.
- The whole part is left out when a reader from outside the team is there: a guest, a guests' channel, or an open guest link of the channel.

## Where does it go, and how is it told apart?
- Into the digest's channel, with a request row marked like the site's own digest: its agent is the setting's writer, `requested_by` is the keeper. "Written today", the dashboard's Assistant card and the change of hands read that row.
- A digest answered after midnight is kept as the day's it was begun on (`ws_keeper_digest_moment()`), so the new day still gets its own.
- The duty's own card says only that the digest was written, never its text: that card stands in another channel with other readers.
- The setting's row says "Written by the Site keeper"; the dashboard's card has the keeper's name and time.

## Symptom: the dashboard's Assistant card says it could not be loaded
- `site_keeper_permission.php` calls `ws_keeper_plan()` without loading `site_keeper_plan.php`. A new reader of the permission outside a job loads both.

Related: docs/memory/workspace/site-keeper-duties.md, docs/memory/workspace/workspace-daily-digest-setting.md

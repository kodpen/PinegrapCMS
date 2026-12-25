---
name: auto-backup-resume
description: The nightly backup goes on where it stopped: slices shared with the update's backup, what counts as whole, when parts are cleared, the late-backup check and alert
module: backup
---

## How does the nightly backup finish on a host whose time limit never suffices?
- Each run writes for as long as its time allows, keeps the place it reached, and the next run goes on from there with the update's own backup step, until the archive is whole.
- An unfinished backup is never listed, downloaded, restored from, sent away or counted; System Status and the bell say when the last whole one is older than the site's schedule expects.

Related: docs/memory/platform/auto-backup-run-claim.md, docs/memory/platform/backup-age-rule.md

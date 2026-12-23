---
name: update-replace-resumable
description: The replace step of an update, Repair Software and the rollback in calls of about 20 s: phases, state in update_stage_*, who may go on, the lock between calls, a cut call, what a given-up run leaves
module: update
---

## Why is the replace step cut into calls?
- One request unpacked, proved, compared and placed the whole package; a proxy cut it on a slow server (HTTP 524, #18285) and every new try began from nothing.

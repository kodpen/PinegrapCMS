---
name: volunteer-waitlist-pass
description: When the volunteer waitlist pass runs: at Sign up before a newcomer, after a volunteer's own place is given up, and in the general job for coming shifts with a free place
module: volunteer_signup, volunteer_messages
---

## What is the rule?
- A free place goes to the first waiting volunteer who fits (`core/volunteer-shift-rules.md`, `pg_volunteer_waitlist_pass()`); the write is `pg_volunteer_waitlist_write()` in `includes/fn/volunteer_signup.php`, under the shift's lock.

Related: docs/memory/core/volunteer-signup.md, docs/memory/core/volunteer-shift-rules.md

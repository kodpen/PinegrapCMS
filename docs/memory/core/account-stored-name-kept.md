---
name: account-stored-name-kept
description: Edit User and the Users list's quick edit keep a stored Username or User Email nobody changed, even one that would be refused today; only a changed value is checked (pg_user_names_to_check())
module: user_write
---

## Why does an account with an old, invalid address save?
- A stored Username or User Email that nobody touched is kept as it is stored and refused by nothing; a changed one is checked as before: its form, and that no other account has it as a username or an address (#21229).
- Symptom fixed: an account with the address `ada at example`, an empty one, `Ada <ada@example.com>`, an empty username, or an address two old accounts share refused every save, a badge or a right included.

---
name: shared-marked-at-once
description: The passive contacts rule marks a shared address or number as soon as it leaves records of it out, before the next contact of the run is judged; what that costs in its 5 seconds
module: privacy_left_behind, privacy_retention
---

## When does the passive contacts rule mark an address or a number?
- As soon as it leaves records of it out, before the next contact is judged (architect, 2026-12-31; #23939): `pg_privacy_shared_mark()`, called by `pg_privacy_rule_one()`.
- Two contacts of one address or one number in one run, or in the round after, both leave what carries only it, in either order.
- One marked within the last day is not marked again. The marks at the end of a round (`pg_contact_left_behind()`) come on top.

## What does it cost?
- 60,000 contacts sharing an address in pairs (MariaDB 10.11), contacts done in 5 seconds: 345 to 417 before, 332 to 442 with it. A shared number: `number-names-counted.md`. (confirmed 1, 2026-12-31)

Tests: `tests/privacy_left_behind_test.php`.

Related: docs/memory/core/address-shared-once.md, docs/memory/core/number-names-counted.md

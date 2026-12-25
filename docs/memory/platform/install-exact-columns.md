---
name: install-exact-columns
description: Which columns the installer keeps in their own character set and comparison (ASCII ids, utf8mb4_bin) when it brings a loaded dump to utf8mb4, and the one list they come from
---

## What does the installer do with a column that is ASCII or utf8mb4_bin?
- It keeps it: the conversion of a loaded dump to utf8mb4 leaves the columns of one list in code as an upgraded site has them.
- The list has a function of its own, compared by a test with `includes/install/baseline.sql` and the migration steps.

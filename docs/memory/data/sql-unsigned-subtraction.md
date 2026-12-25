---
name: sql-unsigned-subtraction
description: Subtracting an INT UNSIGNED column (created_timestamp and the like) fails with error 1690 when the result is below zero, before GREATEST(0, …) sees it; the form to write instead (#20994)
module: campaign_profile_flow
---

## Why does GREATEST(0, a - b) not protect a subtraction?
- With one unsigned operand the result is BIGINT UNSIGNED; below zero is error 1690 ("BIGINT UNSIGNED value is out of range"), on MySQL 8 and MariaDB alike, before `GREATEST` is read. A SELECT fails too, not only a write.
- Write `GREATEST(a, b) - b`: it never goes below zero and gives the same figure for every other row.

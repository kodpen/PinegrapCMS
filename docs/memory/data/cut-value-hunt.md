---
name: cut-value-hunt
description: Bug hunt of values a column cannot hold (2026-12-29), too long texts, too large numbers, words an ENUM lacks: what was fixed, how it was measured, what read clean, what was left
---

## What happens to a value the column cannot hold?
- The session is not strict (`sql-silent-wrong-results.md`): a text is cut at the column's width, a number set to the column's largest, an unknown ENUM word stored as an empty text, and the query answers true.

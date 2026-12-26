---
name: import-zero-dates
description: A date cell of zeros only (0, 0000-00-00 00:00:00, 00/00/0000) in an imported file means no date: which importers read it so, what is still refused
---

## What does a date of zeros mean in an imported file?
- No date, as an empty cell: other systems write `0`, `0000-00-00 00:00:00` or `00/00/0000` where they have none. Import Contacts and Import Users take it as no end of membership, Import Key Codes as a code that does not expire; no word is said and the row is kept.
- Before, only an empty cell and exactly `0000-00-00` were read so: a member's row with `0` was left out as "is not a date", and a key code's row as "is not an expiration date" (#21230, #21240).

Related: docs/memory/core/contact-import-cells.md, docs/memory/commerce/key-code-import.md

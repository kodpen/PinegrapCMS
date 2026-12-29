---
name: field-name-from-accented-label
description: The name made from an accented label (Prénom is prenom, not pr_nom): which names are stored and which are worked out from the label at reading, how the old spelling is still found
module: widgets
---

## What name does an accented label give?
- `prenom`, `telephone`, `ano`, `strasse`: the letters of `pg_transliterate_to_ascii()`, in the browser and on the server.

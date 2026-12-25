---
name: settings-number-typed-fast
description: Settings page guard: a number typed into a masked box and left at once (Tab, Enter, a press elsewhere) is kept whole, as the guard settles whose a change is before the person leaves the box (#20973)
---

## Why did a number typed fast come back in part?
- `settings_commerce.php` › Rewards › Goal: 2500 typed and left with Tab within about 0.1 s went back to 25 with the password manager notice, and Save stored 25 (#20973).

Related: docs/memory/ui/settings-modal-autofill-restore.md, docs/memory/ui/whole-number-input-mask.md

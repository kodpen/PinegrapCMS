---
name: settings-drawer-refused-save
description: A refused save from a Site Settings drawer keeps the drawer and what was chosen, and says why inside the drawer, in the dialog and on a settings page alike
---

## What happens when a save made from a settings drawer is refused?
- The drawer stays open, what was typed and chosen stays, and the reason stands inside the drawer, in the dialog (`pgSettingsModal`) and on a settings page (`settings_<key>.php`) alike.
- Architect's rule; the general one for every drawer is `drawer-refusal-shown-inside.md`.

Related: docs/memory/ui/drawer-refusal-shown-inside.md, docs/memory/ui/settings-drawer-card-form.md

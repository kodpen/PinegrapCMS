---
name: widget-settings-two-windows
description: A system widget's settings changed in two Page Design Studio windows: every row reads the stored settings, changes its own value or list entry and writes; what the form binding clears
---

## How is a widget setting written?
- `_patchSysCfg(sid, mutate)` in `style_designer.src.js`: `get`, the change on what is stored, then `update_config` with the whole settings. A new row writes through it and never sends the settings its window holds: another window (the same widget on another page) may have saved since.
- `mutate` changes one value. A row that is a list changes its own entry in the stored list and never writes the list read off its panel.

Related: docs/memory/designer/design-base-version.md, docs/memory/designer/system-widget-change-checklist.md

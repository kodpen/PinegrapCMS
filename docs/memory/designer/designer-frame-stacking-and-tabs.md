---
name: designer-frame-stacking-and-tabs
description: The Page Design Studio's frame at 1440 px: which layer the page strip's menus, the splitters and the size badge stand in, how a column's tabs keep their words, the code editor's find bar
---

## Why was the splitter drawn over the Add page menu?
- The menu sits in the top bar's own stacking context, under the column splitters (`.sd-panel-resize-handle`), so its own z-index did not help (#20957).

---
name: script-dates-site-format
description: How a script outside the Workspace (designer, picker, document head, prototype comments, queue) writes a date - PGWsDates.text() and .words(), the site's order and clock, the zone
module: core
---

## Which function writes a date in a script?
- `window.PGWsDates` (`assets/js/workspace_dates.js`), the one the Workspace's scripts use (`workspace/workspace-dates-in-scripts.md`), never `toLocaleDateString()` or `toLocaleString()` on a date: the browser's or the panel language's order is not the site's.

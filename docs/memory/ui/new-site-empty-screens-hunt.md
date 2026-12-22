---
name: new-site-empty-screens-hunt
description: Bug hunt of a new site with no records of its own (2026-12-22): the panel's lists, reports, dashboard, ERP and Workspace screens empty, then the first record of each kind
---

## How is a site with no records opened?
- `tools/setup_sandbox.sh` with `design_template=later` added to the installer's post: the baseline is loaded, so no product, order, contact, form or booking exists.

---
name: maintenance-mode-hunt
description: Bug hunt of maintenance mode and health.php (2026-12-20): what was fixed, what read clean, what was left
module: maintenance_mode
---

## What was looked at?
- `includes/fn/maintenance_mode.php`, `health.php`, the Maintenance Mode card and its save (`includes/settings/maintenance.php`, `maintenance.save.php`), the gate in `get_page.php`.

Related: docs/memory/platform/maintenance-mode-health.md

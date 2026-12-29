---
name: system-status-links-exist
description: Every link System Status and the bell write names a panel file that exists; a settings card is linked through pg_settings_link(), never through the retired settings.php (#23321)
module: system_status
---

## Which address does a System Status row take for a setting?
- `pg_settings_link('<category>', 'pgset-<card>')`, with the panel's path before it where the row needs a whole address. The Site Settings window opens from it, and without the window it is a real screen.

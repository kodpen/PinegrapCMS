---
name: designer-home-hunt
description: Bug hunt of the Page Design Studio home (view_system_styles.php): what was fixed, what read clean, what was left
module: designer
---

## What did the hunt look at?
- The home drawn by `pg_designer_start_screen()` (`includes/designer_screen.php`), its script `assets/js/designer_home.js` and the panel actions its menu calls (`designer/design_publish`, `design_rename`, `design_delete`, `template_from_design` in `includes/panel/designer.php`).

---
name: restore-cut-off-backup
description: The install-screen restore refuses a dump that is surely cut off before the site is touched, and asks before a dump whose end cannot be known drops tables that hold rows (#21028)
module: backup_restore
---

## What happens to a backup whose sql.sql is cut off?
- A dump that ends inside a statement, or that carries the software's own heading but not its last line, is refused before anything of the site changes: tables, files and config.php stay.

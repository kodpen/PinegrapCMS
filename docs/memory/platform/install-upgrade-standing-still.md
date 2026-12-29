---
name: install-upgrade-standing-still
description: The upgrade screen's notice while one database statement has run for minutes - full disk, maybe a full disk, or only slow; how it is asked without waiting on a table (#23588)
module: install_first_day
---

## What did it look like before?
- The database server waited for space at 0 MB free and the screen went on with "The upgrade is running" without a cause (#23588).

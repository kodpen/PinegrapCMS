---
name: folder-rights-read-once
description: A user's folder rights and the folders' parents are read once a request: which functions ask, how long the reading is kept, what drops it
---

## How often are a user's rights on folders read?
- Once a request for each user asked about, by `pg_folder_edit_access()` and `pg_folder_private_access()` (`includes/authentication.php`).

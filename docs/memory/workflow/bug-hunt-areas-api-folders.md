---
name: bug-hunt-areas-api-folders
description: Bug hunt of the external API folders resource (includes/api/resources/folders.php): what was read, what was fixed, what read clean
---

## What did the hunt read?
- `includes/api/resources/folders.php` and `tests/api_folders_test.php`: the folder tree, the access each folder is served under, the widening checks on update, create and delete.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-folder-access-widening.md

---
name: api-php-during-update
description: A request to api.php that fails because an update, Repair Software or a rollback replaced files under it answers 503 "updating", not 500 (#23595)
module: update, errors
---

## What does a request to api.php answer when files are replaced under it?
- 503, `Retry-After: 30`, `{"status":"error","code":"updating","message":…,"retry_after":30}`.

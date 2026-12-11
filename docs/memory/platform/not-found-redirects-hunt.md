---
name: not-found-redirects-hunt
description: Bug hunt of the 404 log and redirect patterns (2026-12-11): what was fixed, what read clean, what was left open
module: not_found_log
---

## What did the hunt read?
- The 404 log (`includes/fn/not_found_log.php`, `view_not_found_log.php`), short links as redirects (`includes/fn/short_link_redirects.php`, `router.php`) and the short-link API's redirect routes. In progress.

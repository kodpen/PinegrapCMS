---
name: bug-hunt-areas-visitor-location
description: Bug hunt of the visitor location (IP to country): includes/geo.php, includes/fn/geo.php and their callers (2026-12-05): what it fixed, what read clean
---

## What did the hunt read?
- `includes/geo.php` (the request-time lookup), `includes/fn/geo.php` (when the database is needed, fetching it, building the search files) and their callers.

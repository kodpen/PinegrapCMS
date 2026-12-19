---
name: api-design-bundles-hunt
description: Bug hunt of the Site API's release bundle routes (/design/bundles): what was fixed, what read clean, what was left
module: page_bundles
---

## What did the hunt look at?
- The routes of `includes/api/resources/design_bundles.php` and their rows in `api_schema()`: list, read, add a page, remove a page and its POST twin, publish, take back, each write's dry run and its 409 codes.

---
name: workspace-api-route-files
description: Which of the Workspace's api_*.php files a Site API call loads: the route rows always, a handler's file only when its route is called
---

## Which of the Workspace's route files does a Site API call load?
- The rows of every Workspace route (`includes/workspace/api.php`), so that a route can be found and its right asked. The file of a handler (`includes/workspace/api_*.php`) is loaded when its route is called.

Related: docs/memory/api/api-route-files-load.md

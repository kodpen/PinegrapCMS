---
name: log-and-explorer-links-paging
description: The 404 Log and the File Manager's Short Links send and draw their rows a page at a time (#21095, #21094)
module: list_table
---

## Which lists with thousands of rows open a page at a time here?
- The 404 Log (`view_not_found_log.php`) is read from the server in batches as it scrolls. The File Manager's Short Links are drawn in portions, and a selection covers the rows not yet drawn.

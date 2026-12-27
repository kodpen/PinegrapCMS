---
name: workspace-bulk-scope-and-empty
description: A bulk change reaches all that match, not the ten ids of a cut search (scope search or all), and a field emptied in bulk is written as empty
---

## Which records and which value does a bulk change take?
- The ids of a search that was cut are never the whole set: the scope is `search` or `all`. An empty new value of `set` and `values` is what was asked for and is written.

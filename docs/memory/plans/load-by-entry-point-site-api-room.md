---
name: load-by-entry-point-site-api-room
description: The Site API's load before the release (architect, 2026-12-27): the next cut keeps its ceiling at 136 MB so the trains have room; what a PR does meanwhile
---

## Why does a cut not lower the ceiling this time?
- 2026-12-27: the bare load of a Site API call stood at 135.19 of its 136 MB on PHP 7.1 and grew by about 0.14 a train; the other three loads had room (`tests/request_memory_limit_test.php`).
- `load-by-entry-point.md` lowers a ceiling to the new figure plus 2 after each cut. With several trains an hour before a release those 2 MB fill within hours, and a train stopped by the ceiling stops every PR in it.
- Architect (2026-12-27): the next cut of the Site API's load, in LE4's manner as #21817, keeps the ceiling at 136. What it gains is the trains' room until the release. A ceiling is still never raised for new code.
- The close-out (LE7) measures the four ceilings anew and sets each to its figure plus 2.

## What does a PR do until then?
- The plan's rule, unchanged: a new file that one route, one screen or one job needs is required where it is called, never by a line in a list every call loads.
- A train that reads red on the ceiling: the merging session takes out the PR that brought the most and names its coordinator.

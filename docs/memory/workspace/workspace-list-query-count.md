---
name: workspace-list-query-count
description: The Workspace list and the live look (ws_sync, every 4 s) read the reader's discussions and direct messages together: which reads are by id list, the rule each keeps
---

## Which reads does the list make together?
- `ws_threads_for()` (`threads.php`): the parent channels by id list and one grouped unread count. `ws_directs_for()` (`direct.php`): the people's team membership by list.
- The rows, their order and their unread numbers are those of the reads one by one: a discussion of a channel the reader no longer reads is left out, a person outside the team or disabled leaves the talk read only.

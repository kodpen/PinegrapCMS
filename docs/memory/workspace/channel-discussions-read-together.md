---
name: channel-discussions-read-together
description: How the discussions of a Workspace channel are read by list for the channel screen and the API: what is read ahead, which one-row functions still decide, the query counts, the test that holds them
---

## What does a channel with many discussions cost to open?
- The rows under the messages (`ws_threads_map()`) and the API's list of discussions read what they need by list, not a discussion at a time.

---
name: channel-memory-kinds
description: The three kinds of memory in ws_channel_memory (a channel's, a person's own, the general one): how they are told apart, who reads and writes each, which readers leave a person's out
---

## Which three kinds are there?
- One table, `ws_channel_memory`: `channel_id` set is a channel's record, `user_id` set is that person's own (its `channel_id` is 0), both 0 is the general memory. `ws_memory_kind()` is the one function that tells them apart; a record with both set counts as the person's.

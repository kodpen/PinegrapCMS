---
name: channel-messages-read-together
description: Files, canvases, e-mails, polls and approvals of a channel's messages are read together, not a row at a time: which function reads the list, what each keeps the same, the test that counts
---

## Which reads of a channel's messages go by list?
- The drawing of a page of messages (`ws_message_payloads()`) asks once for the names, versions and parts of every file on it, once for the mail conversations it marks read, once for the channel, the asking application and the people of its polls, approvals and read receipts.

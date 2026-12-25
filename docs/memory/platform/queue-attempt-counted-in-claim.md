---
name: queue-attempt-counted-in-claim
description: A queue of the general job that sends to the outside counts the attempt in its claim, before the send, so a row whose outcome cannot be written stops at the limit
---

## When does a queue of the general job count an attempt?
- In the claim, before anything is sent. The write after the send only records the outcome and does not count again.

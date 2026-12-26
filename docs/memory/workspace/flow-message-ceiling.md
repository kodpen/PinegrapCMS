---
name: flow-message-ceiling
description: A flow writes at most 1,200 channel messages in an hour (#21125): counted for the flow, where the run stops, how the hour is counted without reading the message table
---

## How many messages may one flow write in an hour?
- 1,200 into channels, counted for the flow and not for its owner. The box that would write the next one writes nothing: the run stops there, its report says so and the owner gets a failed run's notice.

Related: docs/memory/workspace/flow-message-brake.md

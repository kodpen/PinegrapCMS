---
name: workspace-flows-ai-box-wait
description: How long an Ask Pinegrap AI box of a flow waits for its answer and why: when it is asked again, what the run keeps of each call without an answer, and the boxes after it in the same turn
---

## When is a box asked again after a call without an answer?
- Soon, not on the hour: minutes that grow with each call without an answer, never before a hold of Pinegrap AI ends, never later than an hour or the box's deadline.
- Before, every failure waited `WS_FLOW_RECHECK` (an hour), so a hold of one minute cost the run an hour, and nine such looks nine hours (#18759).

## What does the run keep of the calls that failed?
- Each reason with its time, also after the box is done, in the box's result text; whoever may not change the flow reads only that Pinegrap AI answered.

## When does the next box start?
- In the same turn: the request that settles the box carries the run on. The boxes are claimed one by one, so nothing runs twice.

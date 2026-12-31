---
name: waiting-copies-follow-their-record
description: In a personal data request what waits in a queue (a webhook's event, a flow's event, queued start or run) is judged as the record it came from
module: privacy_webhook_queue, privacy_flows
---

## Whose is what waits in a queue?
- Architect (2026-12-31): a waiting copy does not behave otherwise than the record it came from. A webhook's event, a flow's event, a queued flow start and a flow's run follow their record's verdict in a personal data request.

Related: docs/memory/core/tied-record-goes-by-owner.md

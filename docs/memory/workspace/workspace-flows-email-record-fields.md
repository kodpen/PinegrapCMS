---
name: workspace-flows-email-record-fields
description: Flow e-mail box's ^^fields^^ built at send from the run's record (subscription product, card link, confirm link), "Add value" group, the not-due line, how a family adds its own file
module: events
---

## Which fields does an e-mail box build at send?
- In a run "A subscription renewal fails", "A subscription is renewed" or "A subscription is cancelled" started: every field the campaign profile of that action has, by the profile's own functions, from the subscription as it stands when the box runs, so also after a Wait box.

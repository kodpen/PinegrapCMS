---
name: workspace-flows-assist-picture
description: How the assistant job of a flow box puts a made picture (m1) or a chosen free photo into a proposal's picture field, when the photo is fetched, and what a refusal at the apply leaves
---

## How does a flow's assistant put a picture on a record?
- `propose_change` takes the id of a made thing (`m1`) or a free photo's source and id for a picture field; the gate asks the field's own area, never the area "Pictures and designs". A photo is fetched when the change is applied, and a refusal there leaves the proposal pending with its reason.

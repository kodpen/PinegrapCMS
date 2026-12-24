---
name: email-campaign-pick-at-send
description: A campaign to a contact group filled by rules picks that group's people when the send starts, not when the campaign is made; hand-kept groups and typed addresses stay as picked
---

## Who does a scheduled campaign to a group filled by rules reach?
- Owner (2026-12-25): who meets the group's rules at the moment of the send. Who left the rule since the campaign was made is dropped, who entered it is added, each under the opt-in and suppression rules of that moment.
- Why: the people were picked when the campaign was made, so a reminder planned a week ahead reached those who had already ordered and missed those who came in since.

Related: docs/memory/core/email-campaign-send-claims.md, docs/memory/core/audiences-overview.md

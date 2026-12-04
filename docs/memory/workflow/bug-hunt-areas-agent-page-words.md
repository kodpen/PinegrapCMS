---
name: bug-hunt-areas-agent-page-words
description: Bug hunt of an agent changing a page's words without the canvas (2026-12-04): replace_text, an application applying its own words-only proposal, the guide; fixed and clean
---

## Which area and files?
- Plan agent-page-words PW1-PW3 (#12826, #12829, #12864): `includes/designer_ai.php` (replace_text, the words-only rule, the apply), `includes/api/resources/design.php` (`design.proposals.apply`), `includes/fn/agent_guide_hints.php`, `includes/fn/agent_guide_panel.php`, `includes/api/schema.php`.
- Hunted in PR `[iş] Bug hunt — agent-page-words`.

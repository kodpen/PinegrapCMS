---
name: claude-plugin-refusal
description: The directory's refusal of the Claude plugin v1.0.0 (2026-12-09), "Reach that is declared but cannot be reviewed" (DP_TAG_BAN): what it rests on, the manifest warnings, the appeal
---

## What did the directory say?
- On 2026-12-09, a day after the scan had passed, an automatic check refused v1.0.0 (`main` at `3d9a39c`): "Directory policy refused this version", status "Needs changes". The security scan passed; validation has warnings.
- The blocking finding, code `DP_TAG_BAN`: "Reach that is declared but cannot be reviewed. This is not allowed in the directory. Remove it, or change the product so that the permitted form applies, and resubmit."
- The Review tab offers "Appeal this decision" once, until 2027-06-09. A new version closes the appeal unless it is refused for the same reason.

## Which reach does it mean?
- Anthropic's pages do not explain the code (read 2026-12-10: the plugin checklist, the submit page, the policy). What follows is the architect's reading.
- `main` declares no server, but the README, all eight skills and both commands tell the person to add `https://<site>/mcp.php` as a custom connector, and tell Claude to work through that server's tools and its `guide_read`. That server is no connector of the directory and is not Kodpen's: no check and no reviewer can look at it.
- Software Directory Policy (2026-10-27), 3F: the developer owns or controls every endpoint the software connects to; a plugin may also connect to a connector approved in the directory. A customer's site is neither. 2F (no behavioural instructions pulled from outside sources) may count as well.
- So leaving the server out of the bundle (`workflow/decisions-made-product-189.md`) did not set 3F aside: the check reads the texts.

## Which form is permitted?
- A server reference to an endpoint the developer controls, or to a connector approved in the directory. For a server whose address is each customer's own, the directory's form is a connector listing with a URL pattern (`claude-connector-form.md`).

## What about the warnings?
- "Unrecognized field in plugin.json", three findings: `documentationUrl`, `supportUrl`, `privacyPolicyUrl`. "Field from another tool's manifest": `icon`. All four are the directory's listing fields (`code.claude.com/docs/en/plugins/manifest-reference`, "Directory listing fields"): Claude Code ignores them, the listing is built from them, and they may stand only in `plugin.json`.
- Owner (2026-12-10): "ekrandaki uyarılar zararsız bile olsa düzeltelim". They cannot go while the bundle is offered to the directory: without them the listing has no privacy policy link, which policy 3A asks for. They leave the manifest once the bundle has left the directory, step KS7 of `plans/claude-site-skills-steps.md`.

## What is done with the bundle?
- Architect (2026-12-10), on the owner's word to decide: no appeal and no patched version. Texts that hide the custom connector would leave the reach as it is. The skills move into the site's own server, and the server goes to the directory as a connector: `plans/claude-site-skills.md`.
- Until that plan's step KS6, `main` of the plugin's repository stays at `3d9a39c`: every push there is scanned as a new version.

Related: docs/memory/api/claude-plugin-submission.md, docs/memory/api/claude-connector-form.md, docs/memory/api/claude-skills-over-mcp.md, docs/memory/plans/claude-site-skills.md

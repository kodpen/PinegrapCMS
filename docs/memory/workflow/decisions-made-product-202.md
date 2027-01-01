---
name: decisions-made-product-202
description: Decisions made, product part 202 (2026-12-10): an AI app connected by sign-in is never offered a tool that moves money; application keys and team tokens keep those tools
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-201.md`.

## May an AI app that connects by sign-in move money? (owner, 2026-12-10)
- Asked on a card, after Claude's directory refused the plugin bundle and its connector form came into view (`plans/claude-site-skills.md`): "Oturum açarak bağlanan yapay zekâya para hareketi yapan araçlar kapansın mı?"
- Owner (2026-12-10): he chose "Evet, hepsine kapansın". A route marked `'moves_money' => true` (`api/api-plugin-scopes.md` lists the sixteen) is neither listed nor run for an OAuth token issued for `mcp`, on `mcp.php` and on the compact address alike, whichever app holds the token.
- Why: the directory accepts no connector that transfers money, and one of its form's acknowledgments says so (`api/claude-connector-form.md`); the plugin's skills already promised that nothing moves money.
- Before: such a route was a tool of a sign-in connection once the person ticked its scope on the consent screen; on the compact address it was called by its own name (architect, 2026-11-20, `decisions-made-product-85.md`). That line now holds only for a caller that is still offered the route.
- Unchanged: an application key and a team devices token keep these tools; the REST API is not touched; the consent screen ticks no record write but under "Change records too" (owner, 2027-01-01, `api/api-oauth-consent-writes-preset.md`).
- Not chosen: "Sadece Claude bağlantısına" (closing them only for Claude's own client, which cannot be told apart reliably) and "Kapanmasın".
- For running sites: from the version that carries step KS2, a connection by sign-in that could refund, buy a label or issue a gift card through MCP no longer can; the person does it in the panel. The refusal says so.

Related: docs/memory/plans/claude-site-skills.md, docs/memory/plans/claude-site-skills-steps.md, docs/memory/api/api-plugin-scopes.md, docs/memory/workflow/decisions-made-product-85.md

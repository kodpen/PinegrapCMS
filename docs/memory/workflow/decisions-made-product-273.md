---
name: decisions-made-product-273
description: Decisions made, product part 273 (2026-12-21): no router or relay on pinegrap.com for a site's MCP traffic; a box on pinegrap.com/claude takes the person to Claude with their own site's address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Is a site's MCP traffic routed through pinegrap.com? (owner, 2026-12-21, in the architect's window)
- Before: the directory's form refuses a URL pattern on a customer's own domain and Anthropic was asked by mail (`decisions-made-product-248.md`); a hub run by Kodpen was left unproposed (`plans/claude-site-skills.md`).
- Owner: "anthropic dönüşü olmadı. bu yol olmayabilir o yüzden bakınıyorum. en iyi yolla mcp yönlendirici yapsak nasıl olur? pinegrap.com/claude/mcp.php yapsak adres istek yapan site için yönlendirse? güvenlik stabilite uygunluk mantık açısından değerlendirsene?"
- The architect's answer: a connector's request comes from Anthropic's servers and names no site, so the site is in the address or kept by a server in between. Three ways were rated and none proposed.
  - A redirect to the site's own address: the token is bound to the address the client connected to and a client drops its Authorization header on a redirect to another host; it would also empty the directory's own-domain check. Not tried; from the protocol's rules.
  - A relay: every site's records and tokens pass through Kodpen, and Claude stops on every site when pinegrap.com stops; against the privacy policy's first line.
  - A subdomain of Kodpen's pointing at a customer's server: fits only sites Kodpen hosts; a customer's server under the product's domain brings cookie scope, phishing and takeover of a dead site's name.
- Proposed instead: route the person, not the protocol. A box on `pinegrap.com/claude` takes the site's address, checks in the browser that a Pinegrap site with sign-in answers there and offers Claude's "Add custom connector" link filled in. Nothing passes through Kodpen.
- Owner: "Evet, yaz". So: no router and no relay; the page is planned, steps KS8b and KS8c of `plans/claude-site-skills-connect-page.md`.

## What stays open?
- The directory listing: if Anthropic answers or opens the pattern to Kodpen, step KS5 goes on as written.

## Is it built?
- Not yet (2026-12-21).

Related: docs/memory/plans/claude-site-skills-connect-page.md, docs/memory/plans/claude-site-skills.md, docs/memory/api/claude-connector-form.md, docs/memory/workflow/decisions-made-product-272.md

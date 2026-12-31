---
name: storefront-api-agentic-commerce
description: Plan (approved 2026-10-19, started by the owner 2026-12-23): public storefront API (customer sign-in, cart, checkout), base for the OpenAI ACP and Google UCP bindings; steps SF1-SF9
priority: 6
---

## Why?
- The external API has products, orders (read, update, ship) and customers, but no cart, checkout, payment or customer sign-in; `/auth/login` is for team devices, and the public session actions serve the site's own JavaScript. Agentic commerce needs that layer: OpenAI's ACP asks for five `checkout_sessions` endpoints with signed order webhooks, Google's UCP for a `/.well-known/ucp` manifest, a feed and a PSP that takes Google Pay tokens.

## What is decided?
- Owner (2026-12-23, `workflow/decisions-made-product-308.md`): the code starts now; it no longer waits for 2026.11.0 to ship. The schema step: `workflow/decisions-made-schema-85.md`.
- The payment driver layer came first and is done (`commerce/payment-driver-layer-decisions.md`); then this API; then the protocol bindings.
- Shape: scope family `storefront:*` and a customer token (`auth_tokens` row of `kind` customer); `/storefront/cart`, `/storefront/checkout`, `/storefront/customer`. Totals come from the server code the widgets use: the express order's totals code is called, never copied (binding).
- ACP: `/acp/checkout_sessions` mapped onto the storefront cart, `API-Version` by the spec, `Idempotency-Key`, HMAC-signed webhooks through the outbound webhook client; delegated payment only where a driver has a network token path.
- UCP: `/.well-known/ucp` only once checkout exists; the feed is the product feed (`commerce/product-feed-serving.md`), its checkout eligibility switched on here.
- Web Bot Auth: the WAF verifies HTTP Message Signatures of known agent directories (`waf/waf-ai-bots-ranges.md`).
- MCP: the routes become tools under the customer's own consent.

## Where is the design? (#3798)
- `storefront-api-callers.md`, `-routes-cart.md`, `-routes-checkout.md`, `-routes-customer.md`, `-cart-token.md`, `-customer-token.md`, `-errors.md`, `-acp-ucp.md`. Guest checkout: cart token and e-mail.

## Which steps are there? (claim as `[plan:storefront-api-agentic-commerce] SF1 — …`)
The plan's holder marks lines `free`; a line without the word waits. Each step reads its design file first; red tests first.

- SF1 (S) `free` The schema step `auth_tokens.kind` with its index, and `kind = 'web'` on every reader `-customer-token.md` names. No route. A cookie sign-in, the session list and the WAF's staff read behave as before.
- SF2 (M) after SF1: the `storefront:*` scopes and the customer token: sign-in, sign-up, refresh, sign-out, reset (`-callers.md`, `-customer-token.md`, `-errors.md`).
- SF3 (M) after SF2: the cart token, `pg_storefront_with_cart()`, the cart routes, shipping methods and choice.
- SF4 (M) after SF3: checkout routes and the totals parity test.
- SF5 after SF4, cut in four, SF5a to SF5d (`-checkout-steps.md`): the input split of `submit_order()`, confirm, the payment services.
- SF6 (M) after SF2, beside SF3 when its files are free: profile, orders, addresses, returns.
- SF7 (M) after SF5 and after 2026.11.0 is cut (owner 2026-12-30, `workflow/decisions-made-product-488.md`): the ACP translators and signed order webhooks; the open questions of `-acp-ucp.md` go to the architect first.
- SF8 (S) after SF7: the UCP manifest and the feed's checkout eligibility.
- SF9 (S) after SF1: Web Bot Auth signatures in the WAF.

## Open?
- Which agent platforms matter for Turkish merchants first; looked at again each quarter. Trendyol and Hepsiburada stay the real channels.

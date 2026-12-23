---
name: api-storefront-customer-token
description: The storefront:* scopes and the shopper's customer token (SF2): sign-in, sign-up, refresh, sign-out and password reset routes, who the shopper is, limits, what stays out of every log
---

## What are the `storefront:*` scopes?
- `storefront:read`, `storefront:cart`, `storefront:checkout`, `storefront:customer`: one group of `api_scope_groups()`, for an application that sells on the site's behalf. None implies another scope and no other scope implies one.
- The owner's ceiling: a person with the e-commerce right (roles 0 to 2, or `manage_ecommerce`). A team device session never holds one.

## What is a customer token?
- A row of `auth_tokens` with `kind = 'customer'` (`core/session-row-kind.md`). It names the shopper and holds no scope: the application's scopes open the routes.

Related: docs/memory/core/session-row-kind.md, docs/memory/api/api-device-sessions.md, docs/memory/plans/storefront-api-customer-token.md

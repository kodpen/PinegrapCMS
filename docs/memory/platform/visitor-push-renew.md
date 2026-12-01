---
name: visitor-push-renew
description: Visitor notifications when the browser renews its push subscription: the site worker's pushsubscriptionchange, the door's renew action, the row kept in place
module: site_push
---

## What happens when a push service renews a visitor's subscription?
- The site's worker (`assets/js/pg_site_push_sw.js`, `renew()`) handles pushsubscriptionchange: it takes the browser's new subscription, or makes one with the old subscription's key, and posts `action=renew` with the kept secret, the endpoint and the keys to `site_push.php`.
- `pg_site_push_subscription_renew()` checks them as a subscribe does and moves the secret's row to the new endpoint: id, secret, language, account and waits (stock, order) stay; queue rows waiting go to the new endpoint; no consent row (not a new yes).
- An unknown secret answers 400 `subscription`: the worker then posts `subscribe` and keeps the new secret in IndexedDB. A browser with no kept secret asks nothing.

## Why?
- Bug hunt (2026-12-01): the worker had no such handler, so a renewed endpoint never reached the site. The old one answered 404/410, the sender deleted the row, and the block still showed "Notifications are on." The subscriber was lost without a sign. The panel's own worker (`sw.js`) already handed a renewed subscription over.

## What is not covered?
- A new endpoint already kept as another row (the unique `endpoint_hash`): the update fails (500 `save`) and the worker leaves it.

Related: docs/memory/platform/visitor-push-rules.md, docs/memory/platform/visitor-push-block.md

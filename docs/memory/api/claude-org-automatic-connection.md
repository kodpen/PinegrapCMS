---
name: claude-org-automatic-connection
description: Claude's organization setting "Automatic connection" fails against a Pinegrap site with 401 invalid_client at the token exchange: a site signs each person in by browser only; how a member connects
---

## What is the symptom?
- In Claude's organization settings, Connectors, a custom connector's page, Settings, Authorization: "Automatic connection" with "Set up" ("Otomatik bağlantı", "Kur" in the Turkish app), beside "Sign in in the browser".
- Its test passes three steps (eligibility, discovering the authorization server, signing the identity assertion) and fails at the exchange for an access token: `401 invalid_client`, with the advice that the site "doesn't recognize Claude". Continue stays off.
- Seen on 2026-12-08 against the owner's test site.

## Why?
- The setup asks the site's token endpoint for `grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer`, with Claude's client-ID metadata document as `client_id` and no client authentication. Claude would then tell the site each member's e-mail address and an identifier, with no sign-in on the site.
- A site offers `authorization_code` and `refresh_token` only (`pg_oauth_metadata()` in `includes/oauth/server.php`): each person signs in on the site and allows the rights on its consent screen.
- Nothing is wrong on the site. Close the dialog and leave "Sign in in the browser" on.

## How does a member connect?
- A custom connector of the organization shows to every member under Plugins; "Connect" opens the site's consent screen in the browser, for the account signed in on the site there.
- The consent screen comes with every area's read right and Workspace read and write ticked, and no other write right: a change then arrives as a card in the Workspace.
- The connection belongs to the Claude account that made it; another member connects again.
- On the site, Connected applications lists one row for each connection, each with End connection. A new password, or signing out everywhere, ends every connection of the account.

## Is the grant to be built?
- Not decided, and not a session's call: the site would take Claude's word for who a member is, in place of the person's own sign-in and consent. It goes to the owner as a product question when somebody asks for it.

Related: docs/memory/api/claude-connector-listing.md, docs/memory/api/claude-connect-button.md

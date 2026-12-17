---
name: github-channel-links-hunt
description: Bug hunt of GitHub channel links and github_webhook.php: a left-behind hook no longer bans GitHub's addresses, ending the account names the hooks GitHub kept; what read clean
module: github_links
---

## What was fixed?
- A hook left in a repository (a removal GitHub refused, a save whose answer was lost, a link id handed out again) kept posting from GitHub's servers; each 401 was a firewall offence, so a few deliveries banned GitHub's address and every other link stopped. Now only a wrong signature for a link that exists, whose secret opens and whose hook it is (`X-GitHub-Hook-ID`) counts (`pg_github_refusal_is_offence()`). The answer stays the same 401.
- Disconnect of the GitHub account on Connections removed its links and said only "… was disconnected."; a hook GitHub would not delete was then named nowhere. The warning now lists those repositories.

## What read clean?
- HMAC: `hash_equals`, `sha256=` only, empty secret never matches, a missing header refused; one link's secret is never tried for another (the row is read by the address's id).
- Replays: unique (link, delivery id) with `INSERT IGNORE` before writing, kept 7 days (GitHub's Redeliver reaches 3); ping and unknown events answer 200 after the signature.
- 1 MB limit read before the signature; a removed link answers 401; an archived or deleted channel answers 500 with the reason on the card.
- Card, Save and Remove: manager with the Workspace settings right, CSRF token on Connections, every value escaped; the secret never leaves the server, transport errors carry no token. The firewall reads no JSON body, so a title cannot trip its signatures.

## What was left?
- A save whose hook call timed out deletes the row while GitHub may hold the hook; the card says GitHub could not be reached. Harmless to the firewall now.

PR: #16122.

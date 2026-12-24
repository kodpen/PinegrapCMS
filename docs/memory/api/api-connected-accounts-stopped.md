---
name: api-connected-accounts-stopped
description: Who is told that a connected account stopped (status reauth) and has to be connected again: the operations alert of the site's accounts, the owner's bell row of a person's own
module: connect
---

## Who is told that a connected account stopped?
- One of the site's own accounts: the operations alert `connection_stopped`, "A connected account has to be connected again", once per stop. It names the provider and the account and opens the account's place on Connections.
- A person's own account (`user_id` > 0): a bell row for that person alone; nobody else reads it.
- Until this, only the Connections screen and one Site Log line said it.

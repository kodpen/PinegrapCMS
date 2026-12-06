---
name: cloudflare-connection
description: The Cloudflare connection: API token sealed in the connect_apps row "cloudflare", zone in its options, typed on its page of Connections
module: cloudflare_connection
---

## Where is the connection kept?
- In the `connect_apps` row of provider `cloudflare` (`includes/fn/cloudflare_connection.php`). No schema step.

Related: docs/memory/platform/cloudflare-keys-drawing.md

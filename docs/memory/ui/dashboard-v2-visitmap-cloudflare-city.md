---
name: dashboard-v2-visitmap-cloudflare-city
description: Why the Visitor map card shows countries only behind Cloudflare: CF-IPCity needs the zone's visitor location headers on; Cloudflare Tunnel and Trusted Proxies
---

## Why does a site behind Cloudflare show countries only?
- Cloudflare sends `CF-IPCity` only when the zone's Managed Transform "Add visitor location headers" (Rules › Settings) is on; it is off by default (dev had it off: `HTTP_CF_IPCOUNTRY` but no `HTTP_CF_IPCITY`). Only later visits carry a city.
- Behind Cloudflare Tunnel the peer is `::1` or `127.0.0.1`; the header is believed only when that address is in Trusted Proxies (dev lists `::1`; the firewall screen then says the location comes from Cloudflare).

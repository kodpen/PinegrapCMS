---
name: connections-registry-rows
description: Every row of the registry of outside services by group: the place of its setting (Site Settings card or screen) and how its state is read, and the services that show no state, with why
module: connections_registry
---

## Where is each set, and how is its state read?
- The rule and the reader kinds: `connections-registry.md`. Cards are `#settings/<category>/<card>`; the code is the source, this file its map.
- Payments (`commerce/pgset-payments`): the eight card gateways (`connections.php`) by `pg_payment_gateway_ready()`; Stripe, PayPal, PayTR, Givex (`connections.php`) by `pg_payment_connection_ready()`.
- Shipping (`connections.php` since CX11g3, found at `pgset-shipping`): Geliver, Basit Kargo, Kargonomi, Aras Kargo, Shippo, Sendcloud by `pg_label_ready()`; UPS, FedEx, USPS by `pg_carrier_api_connected()`; ShipWorks (the card) none.
- Marketplaces and feeds: n11, Trendyol, eBay (`marketplace_settings.php`) by their account; Google Merchant Center (its page, found at `pgset-feeds`) by the Google account for `merchant_center`; OpenAI product feed none.
- E-documents: Paraşüt, Logo İşbaşı (`connections.php` since CX11h, found at `accounting/pgset-invoice`) by the active e-document provider; VIES (`pgset-store`) none.
- E-mail: Postmark, Mailgun, Brevo, Resend, Amazon SES (`email/pgset-mail-system`, How e-mail leaves) by the app `mail_<key>`; Gmail and Microsoft 365 mail (the same place) by the account for `mail` (Microsoft's also covers `mail_read`); Mailchimp (`connections.php`) by `MAILCHIMP`.
- SMS and messaging (`contact/`): Netgsm, İleti Merkezi, Twilio (`connections.php` since CX11d2) by the app `sms_<key>`; İYS, WhatsApp (since CX11d) by the app `iys` / `whatsapp`; Slack, Microsoft Teams, Telegram (`connections.php` since CX11j2) by a stored target of that kind.
- Files and backups (`maintenance/pgset-backup`): Google Drive, OneDrive, Dropbox by the account for `backup`.
- Sign-in (`security/pgset-signin`): Google, Microsoft, Apple by `pg_signin_enabled()`.
- Calendars and notes: Google Calendar, Outlook Calendar (`workspace_team/pgset-ws-calendar`) by the account for `calendar_sync`; OneNote (`connections.php`) by the account for `notes`.
- Analytics and search: Google Analytics (`connections.php`, found at `privacy/pgset-analytics`) by its tag and Google account; Google Search Console (`search_console.php`) by its Google account; IndexNow (`connections.php`, found at `seo/pgset-seo`) by `INDEXNOW_KEY`.
- Maps and places: Google Places, Mapbox, Photon (pages; `pgset-address-autocomplete`) by the app `addr_<key>`; Google reviews (page; `api/pgset-google-reviews`) by `pg_grev_configured()`; DB-IP (`firewall/pgset-countries`) none.
- AI (`workspace_assistants/`): Pinegrap AI by `ws_ai_ready()`; 3D drawings (`connections.php`, `ui/connections-drawing-3d-page.md`) by `pg_drawing_3d_offered()`; Claude by `ws_claude_ready()`; OpenAI, Anthropic, Gemini, Mistral, DeepSeek, OpenRouter, Azure OpenAI (`connections.php`, each its own page since CX9a, `ai-connections.md`) by `pg_ai_connection_ready()`, the key stored as the provider's connection; Google Cloud Translation (`connections.php` since CX11c, `ui/connections-google-translate-page.md`) by `TRANSLATION_GOOGLE_KEY_ENC`.
- Protection: Cloudflare (`connections.php`, role 0, `platform/cloudflare-connection.md`) by `pg_cloudflare_connected()`; Turnstile, hCaptcha (`security/pgset-captcha`) by the app `captcha_<key>`; StopForumSpam by `pg_form_spam_enabled()`.
- Other: GitHub (`connections.php`, its own page since #10418) by the account for `channel_links`; Unsplash (`connections.php`) by the app `unsplash`; ActivityPub (`fediverse/pgset-fediverse`) by `pg_ap_enabled()`; Frankfurter, HexaRate (`maintenance/pgset-cron`) none; Pinegrap licence and updates (`general/pgset-software`) by `SUBSCRIPTION_KEY`.
- MCP connectors (`workspace_assistants/pgset-ws-mcp`): the 12 of `ws_mcp_catalogue()`, each by a server added from its entry.

## Which services show no state, and why?
- ShipWorks signs in as a site user; OpenAI feed is a fetched file; VIES has no key, runs whenever tax is on; DB-IP is a free database; Frankfurter, HexaRate need no account.

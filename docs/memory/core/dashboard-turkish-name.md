---
name: dashboard-turkish-name
description: The Turkish for the Dashboard screen is "Pano"; "Panel" names only the whole admin panel; third-party "Dashboard" product names stay as they are.
---

## What is the Dashboard screen called in Turkish?
- "Pano", everywhere the screen is named: the menu item, the screen title (the `Welcome` key on `welcome.php`), breadcrumbs and back buttons ("Panoya Dön"), settings that name the screen, and the assistant talk's place line.
- Inflections follow the word: Panoya, Panoda, Panodaki, Panodan, Panonun, Panoyu.
- Owner decision 241 (`workflow/decisions-made-product-241`, the product decisions list).

## When does "Panel" stay?
- When it means the whole admin panel (the back office): "Admin panel", "Panel teması", "paneli kullanan herkes", "Back to the control panel".
- Pane and offcanvas words ("Sekme Paneli", "Yan panel") are a different word and stay.

## Do third-party dashboards change?
- No. A product name stays in English: "Stripe Dashboard", "PayPal Developer Dashboard".
- A provider's own screen named generically ("payment provider dashboard", "Shippo dashboard", "Cloudflare dashboard") keeps its "paneli" wording; it is not the Pinegrap Dashboard.
- Template demo text (a forum's "moderation dashboard", a workshop's "sales dashboard", a car's dashboard) is not the screen either.

## How is a Turkish value changed?
- Only with `php tools/tr_add.php --replace "English" "Türkçe"`, never by hand (`core/` language rules).
- The `Welcome` key is the screen title alone. A greeting takes `lang(array('string' => 'Welcome (a greeting)', 'if_known' => true)) ?? lang('Welcome')` ("Hoş geldiniz"): the recipe `welcome_contact`, the welcome message of a volunteer programme. With the bare key a new customer got an e-mail with the subject "Pano" (#21205).

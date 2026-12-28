---
name: panel-account-button-phone
description: Account button of the panel top bar on a phone: the 34px avatar is the button, no second disc at rest, and the licence gem on its rim clear of the initials, at every width
---

## How is the account button drawn below 768px?
- `#user_menu_toggle.pg-acctbtn` is the avatar itself: one 34px disc (the size of `.pg-avatar-34`) in the middle of its 44 × 44px place, no disc behind it at rest. Before, a tinted 44px disc stood behind a 28px avatar, which looked shrunken (#21788).
- A ground (`--pg-tint-hover`, the neighbours') shows only in hover, keyboard focus and while the menu is open.
- The chevron (`.pg-chev`) is `display: none`; the name (`.pg-acctname`) is already hidden below 1024px. The button keeps its `title` and opens the account menu's sheet.
- The rules are `.software-container:not(.pg-bar-in-drawer) #header …` in a `@media (max-width: 767.98px)` block of `assets/css/backend.src.css`, so the full button in the main menu's drawer is not touched; the gem's place there is a `.pg-bar-in-drawer` rule of its own.

## Where does the licence gem sit?
- `.pg-lic-badge` (16px, a 2px ring; markup in `includes/fn/output.php`) sits on the avatar's upper rim, clear of the initials: top -7px, right -5px on the 34px avatar; top -10px, right -6px on the 28px one from 768px up. In Page Design Studio's drawer it takes the 28px avatar's place below 768px and keeps -3px, -3px from there up.
- Up rather than out: wide letters ("MW") nearly fill the avatar's width, and to the right stands the name.
- At -3px, -3px gem and ring reached 6px into the letters at every width; the drawer kept that fault until its own phone rule.

## Why?
- Owner (2026-12-26, a phone picture, about 384px, dark): the avatar looked shrunken and the gem covered the second letter; the avatar is the button and no letter is covered.
- Owner (2026-12-04, #13273) stands: small, without its arrow.

## How is it tried?
- On a sandbox a licence key outside the alphabet (`BADKEY` in `config.subscription_key`) draws the gem in its error colour without asking the licence server.
- `tests/panel_header_phone_test.php` holds the size, the grounds and the gem's places.

Related: docs/memory/ui/panel-top-bar-phone.md, docs/memory/platform/license-check.md, docs/memory/ui/panel-avatar-sites.md

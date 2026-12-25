<p align="center">
  <img src=".github/readme/logo.webp" width="440" height="111" alt="Pinegrap: the astronaut squirrel in its space window and the Pinegrap wordmark">
</p>

# Pinegrap CMS

**English** | [Türkçe](README.tr.md) | [Deutsch](README.de.md)

![PHP Version](https://img.shields.io/badge/PHP-7.1%20--%208.6-777BB4?style=flat-square&logo=php)
![Database](https://img.shields.io/badge/MySQL%205.7%2B%20%7C%20MariaDB%2010.2%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)
![Status](https://img.shields.io/badge/Status-Active%20Development-success?style=flat-square)

Pinegrap is an open-source, all-in-one website platform written in PHP. A website with its own design, an online store, accounting (ERP), a team workspace and an external API live in one codebase, and a new site can be up in minutes from a ready-made design template. A built-in MCP server lets AI apps such as Claude and ChatGPT work on the site with a person's own permissions.

Pinegrap grew out of LiveSite and has been developed by Kodpen since 2017. It runs wherever PHP runs, from a shared cPanel account to a dedicated IIS server, with no Composer step, no build pipeline and no outside service to set up.

<p align="center">
  <img src=".github/readme/editor.webp" width="100%" alt="The visual page editor with the Online Store template open: the page tree on the left, the hero block selected on the canvas, its options on the right">
</p>

<p align="center">
  <a href="https://youtu.be/iNKmNeI_vMo">Watch Pinegrap in 85 seconds</a> ·
  <a href="https://youtu.be/FMUcJ0iMRPk">How Pinegrap is built (15 minutes)</a> ·
  <a href="https://youtu.be/xpqrF2ETD6k">Pinegrap AI at work</a>
</p>

---

## Links

| | |
|---|---|
| **Website** | [pinegrap.com](https://pinegrap.com) |
| **Features** | [pinegrap.com/features](https://pinegrap.com/features) |
| **Documentation** | [pinegrap.com/introduction](https://pinegrap.com/introduction) |
| **Changelog** | [pinegrap.com/changelog](https://pinegrap.com/changelog) |
| **Live demo** | [demo.pinegrap.site](https://demo.pinegrap.site) |
| **Videos** | [pinegrap.com/media](https://pinegrap.com/media) |

---

## Try the demo

[demo.pinegrap.site](https://demo.pinegrap.site) is a **demo installation** of Pinegrap for anyone who wants to try it before installing: look around the site, open the control panel and build a page with the visual editor. Please do not enter real personal data or payment details there.

---

## What's inside

A short overview of the main parts; the full list is on [pinegrap.com/features](https://pinegrap.com/features).

### Page Design Studio and Artifact Canvas

Build the site visually, and make its pictures, animations, videos and presentations in the same panel.

* **Page Design Studio:** drag-and-drop pages on Bootstrap 5 or your own CSS, with looks and colour palettes, background layers (colour, gradients and pictures), shared components, interactions (entrance effects, hover and click, sticky, parallax), video heroes, and responsive images sent as AVIF or WebP at the width each screen needs. A code editor beside the canvas opens the page's HTML and the design's CSS and JS files, with Emmet and find and replace.
* **Publish with care:** drafts, a revision history that compares any earlier publish with the page and loads it back, a time to go on the site and a time to come off it, A/B experiments, content for chosen audiences, and clickable prototypes shared by a link where reviewers pin comments on the pages.
* **Start fast:** describe the site in a few words and Pinegrap plans the pages, then makes them with the menu, header, footer and theme as a draft design. Or choose one of more than 50 design templates (Online Store, Restaurant, Hotel, Clinic, Law Firm, News Portal, Online Courses and many more), each with a live preview, or import an HTML / ZIP design or an export from WordPress, WooCommerce or Shopify.
* **Artifact Canvas:** Pinegrap's own image editor, written from scratch and used wherever a picture is edited. Photo and vector tools, layers and groups, Remove background, redaction that pixelates, blurs or covers an area, SVG in and out, thirty ready designs, text styles and font pairs, icons, and photos from Unsplash and Openverse; one design resized to other sizes in a click.
* **Animation, video and slides:** layers animated on a timeline, moves recorded by dragging a layer while time runs, a layer that follows an area of a video, and music and sounds. The result is saved as GIF, animated WebP, APNG, MP4 or WebM; scenes are saved as a PowerPoint (.pptx) presentation.
* **Pictures in every language:** the texts in an Artifact Canvas picture are translated together with the site, and each language's page shows its own picture, drawn again with the translated texts.
* **Files:** a file manager with previews of Word, Excel and PowerPoint files (Word and Excel files can also be edited), one picker for files, pictures and pages on every screen, files picked from Google Drive, OneDrive and Dropbox, and S3-compatible storage.

### E-commerce and ERP

Sell in your own store and on marketplaces, and keep the books in the same database.

* **Catalog:** variants, bundles made of other products, stock per warehouse and shop, the lowest earlier price shown beside a discount, product questions, verified-buyer reviews, wishlists and back-in-stock e-mails.
* **Selling:** campaigns, coupons, gift cards and store credit, subscriptions charged on stored cards, cart quotes sent as a link, markets with the buyer's currency, rounding and fixed prices, and the EU VAT rate by the buyer's country with a one-stop-shop (OSS) report.
* **Payments:** Stripe (cards with 3-D Secure, Apple Pay, Google Pay, iDEAL, Bancontact, EPS, Przelewy24, Klarna, Afterpay / Clearpay), PayPal, iyzico and PayTR, and a point-of-sale screen for the counter.
* **Shipping and returns:** carrier labels through Shippo, Sendcloud and other services, pickups and customs data, live shipping rates at checkout, shipment tracking for guests, and customer returns with the refund sent through the payment provider.
* **Marketplaces and feeds:** selling on eBay, Etsy, Trendyol and n11 with stock, prices and orders kept in step, and daily product feeds for Google Merchant Center and AI shopping assistants.
* **ERP:** customer and supplier accounts, invoices, quotes, waybills, purchase orders, stock, cash and bank, and reports. Web orders are invoiced on their own when paid or shipped; Xero sync; e-Invoice / e-Archive through Logo İşbaşı or Paraşüt.

### Workspace

Where the team and its AI agents work on the site together.

* **Channels and tasks:** team channels with tasks, decisions and files, a plan board, a calendar, approvals, time tracking, guest rooms for customers, and commands such as `/price` and `/stock` that change a record from the channel.
* **Calls and e-mail:** voice and video calls for up to four people with screen sharing and guests joining from a link, and mailboxes that bring incoming e-mail into a channel, with an E-mails screen to answer and forward.
* **Notes:** personal and shared note groups with a PIN lock, Notion and OneNote pages, and notes brought in from Obsidian, Notion, Joplin or Bear and taken out as Markdown.
* **Tables and flows:** workflow tables with typed columns, lookups, totals and a board view; flows drawn on a canvas as boxes and arrows, with loops, Pinegrap AI steps and MCP tool steps, followed box by box as they run.
* **Agents:** Pinegrap AI, Claude or your own agents answer in channels, take on tasks and build live pages and canvases bound to the tables. Each agent works within its allowed risk tier, and its changes can be undone for 7 days.

### Connections and AI integrations

Open to the AI apps and services you already use.

* **MCP server and OAuth 2.1:** Claude, ChatGPT and other AI apps connect to the site with a person's own permissions and work through hundreds of tools across pages, the store, the ERP and the Workspace.
* **External API:** scoped keys, an OpenAPI description, webhooks, and ready connections for automation platforms, with event subscriptions made on the panel.
* **Connected services:** Google and Microsoft accounts for e-mail and for backups to Google Drive, OneDrive or Dropbox; Google Analytics, Search Console and Merchant Center; Slack, Microsoft Teams and Telegram for alerts; GitHub, Notion, Linear and other MCP servers added to the Workspace in one click; address autocomplete, Cloudflare Turnstile and hCaptcha, SMS providers, MailChimp and Cloudflare.
* **AI in the product:** Write with AI drafts product descriptions, page titles and descriptions with Pinegrap AI or the browser's own AI; assistants answer voice messages aloud; the site publishes llms.txt and sets rules for AI crawlers; Visitors shows which AI crawlers read the site and the visits AI assistants send to it.

### Also inside

* **Content:** pages, blog, photo galleries, menus, comments, forms with conditional fields, steps and a payment step, double opt-in, calendars with reservations, appointment booking, online courses with progress and certificates, site search, review dates for pages, a Recycle Bin, and posts followed from Mastodon and the Fediverse.
* **Multilingual sites:** pages, the store, forms, e-mails and the texts inside pictures served in other languages under a prefix such as `/en/`, a Translations screen with several translation engines, and automatic language redirection.
* **Sign-in, security and privacy:** sign in with Google, Microsoft or Apple, two-step sign-in and passkeys, roles, a built-in web application firewall with bot control, rate limits, country restriction and security headers, signed software updates, and personal data export and erasure for GDPR requests.
* **Operations:** a Visitors overview with real-user page speed, an SEO score, a nightly accessibility report (WCAG 2.2), a built-in page cache, redirects with a 404 log, operations alerts, System Status with one-click repairs, scheduled backups with remote copies and a backup before every update, and a maintenance mode.
* **Control panel:** English, Turkish, German, Spanish and French, installable as an app, a dashboard each person arranges, and a "?" button on every screen that opens its documentation on pinegrap.com.

### Proudly monolithic

* **No Composer, no build pipeline, no `node_modules`.** Upload the files, run the installer, done.
* **One codebase, one deploy.** Everything ships together and is upgraded together through versioned upgrade steps.
* **Runs where PHP runs.** A codebase with a production lineage going back to 2001 that still deploys over plain FTP if it has to.

---

## Screenshots

<table>
  <tr>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/dashboard-dark.webp">
        <img src=".github/readme/dashboard-light.webp" alt="The dashboard: today's orders and visits, goals, System Status and a Connect Claude card">
      </picture>
      <p align="center"><sub>Dashboard: the day's figures, goals and System Status</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/workspace-dark.webp">
        <img src=".github/readme/workspace-light.webp" alt="Workspace: a team channel with a checklist, mentions, and tabs for decisions, tasks and files">
      </picture>
      <p align="center"><sub>Workspace: team channels with tasks, decisions and files</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/store.webp" alt="A store home page made from the Online Store template: search, category menu, campaign blocks and categories">
      <p align="center"><sub>A store made from the Online Store template</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/orders-dark.webp">
        <img src=".github/readme/orders-light.webp" alt="The orders screen: sales totals, a top-products chart, payment methods and the order list">
      </picture>
      <p align="center"><sub>Orders with sales charts and filters</sub></p>
    </td>
  </tr>
</table>

<p align="center">
  <img src=".github/readme/phone-store.webp" width="24%" alt="The store's home page on a phone">
  <img src=".github/readme/phone-products.webp" width="24%" alt="The store's products with prices and Add to Cart buttons on a phone">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/phone-dashboard-dark.webp">
    <img src=".github/readme/phone-dashboard-light.webp" width="24%" alt="The dashboard on a phone">
  </picture>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/phone-workspace-dark.webp">
    <img src=".github/readme/phone-workspace-light.webp" width="24%" alt="A Workspace channel on a phone">
  </picture>
</p>
<p align="center"><sub>On a phone: the store, its products, the dashboard and Workspace</sub></p>

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard-visitor-map.webp" alt="The dashboard: the day&#039;s figures, a visitor map, goals and the latest orders">
      <p align="center"><sub>Dashboard with the visitor map</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/agent-chat.webp" alt="Claude answering a question from the team in a Workspace channel">
      <p align="center"><sub>Claude in a channel</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-dashboard.webp" alt="The ERP overview: receivables, payables, the month&#039;s sales and profit, cash and bank, aging">
      <p align="center"><sub>ERP: cash, bank and receivables</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-invoices.webp" alt="The invoice list: number, dates, account, status and the amount still due">
      <p align="center"><sub>ERP invoices</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-calendar.webp" alt="The Workspace calendar: the month&#039;s tasks, plan items and each person&#039;s load">
      <p align="center"><sub>Workspace calendar</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-board.webp" alt="The planning board: each team member&#039;s week and how full it is">
      <p align="center"><sub>Planning board</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/automation-flow.webp" alt="An automation flow: a time trigger, a low-stock condition and a notification">
      <p align="center"><sub>Automation flows</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/connections.webp" alt="The Connections screen: outside services the site works with and their state">
      <p align="center"><sub>Connections</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/page-designer.webp" alt="The Page Design Studio: a heading is selected on the canvas and its text is rewritten in place">
      <p align="center"><sub>Page Design Studio</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/artifact-canvas.webp" alt="Artifact Canvas: text layers over a photo, with font pairs to choose from">
      <p align="center"><sub>Artifact Canvas</sub></p>
    </td>
  </tr>
</table>

---

## System requirements

| | |
|---|---|
| **PHP** | 7.1 to 8.6. Every change is tested on PHP 7.1 and 8.6. For a live site, use a PHP version that still receives security updates. |
| **Database** | MySQL 5.7 or later, or MariaDB 10.2 or later (the installer refuses MySQL 5.6 and MariaDB 10.1) |
| **Web server** | Apache or LiteSpeed with `mod_rewrite`, Microsoft IIS with URL Rewrite, or nginx |
| **PHP extensions** | `mysqli`, `mbstring`, `openssl`, `curl`; GD or Imagick for images; `zip` for updates, backups and imports |
| **Write access** | `pinegrap/data/` for the configuration, backups and temporary files; the whole `pinegrap/` folder for updates from the control panel |

---

## Installation

### 1. Get the files

**Download Assistant (quickest):** upload [`download_assistant.php`](download_assistant.php) to your web root, open `https://your-domain.com/download_assistant.php` and click **Install**. It downloads the latest stable package, unpacks it into `pinegrap/` and opens the installation wizard.

**From GitHub:** download the latest release from [GitHub Releases](https://github.com/kodpen/PinegrapCMS/releases), or clone the repository, and upload the files to your document root (or a sub-folder). The `main` branch holds released versions; work in progress lands on `development`.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
```

### 2. Run the installation wizard

1. Create an empty MySQL / MariaDB database and a user with full privileges on it.
2. Open `https://your-domain.com/pinegrap/install/` and follow the five steps: **Language** (the control panel's language, and a new site or a backup from the server or a zip file), **Database**, **Administrator** (the first account), **Design** (the starter site or a design template; a backup skips it) and **Summary**, which starts the installation.
3. The installer creates the tables, writes `pinegrap/data/config.php` with a generated encryption key, and writes the web server rules: `.htaccess` on Apache, `web.config` on IIS, or `nginx.conf.sample` for you to copy into your nginx server block.

### 3. Schedule the general job (recommended)

```cron
* * * * * php /path/to/pinegrap/job.php
```

One scheduled task is enough. In **Settings › General › Cron Jobs**, turn on **Run Cron Jobs Automatically** and select the jobs the general job should run for you, one per turn: e-mail campaigns, webhook delivery, the search index, SEO checks, backups and others. The same card lists the exact command for every job if you prefer separate schedules (on Windows, use Task Scheduler).

---

## Try it with Docker

The [`docker/`](docker/) folder holds a Docker Compose stack: nginx, PHP-FPM, the general job and MariaDB 10.11, each in its own container. It is the quickest way to try Pinegrap on your own machine and can run a site on a server you manage; the installation above stays the main way.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
cd PinegrapCMS
docker compose -f docker/docker-compose.yml up -d
```

Open `http://localhost:8080/pinegrap/install/` and run the installation wizard. On its database step enter `db` as the **Database server**; the database name, username and password are all `pinegrap` (or what you set in `PG_DB_NAME`, `PG_DB_USER` and `PG_DB_PASSWORD`).

**Without the wizard:** name the first administrator before the first start and the starter site is installed for you:

```bash
PG_INSTALL_ADMIN_EMAIL=you@example.com PG_INSTALL_ADMIN_PASSWORD='<your password>' \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

The password needs at least 10 characters, with a capital letter, two numbers and a symbol; with a weaker one nothing is installed and the log says so.

The site is then at `http://localhost:8080/` and its control panel at `http://localhost:8080/pinegrap/`.

* **Images:** without `--build`, Compose uses the images published for every release, `ghcr.io/kodpen/pinegrap-app` and `ghcr.io/kodpen/pinegrap-web`. It pulls them when they are not on the machine yet, and builds them from the files of your copy only when they cannot be pulled. `docker compose -f docker/docker-compose.yml pull` fetches them ahead of time and replaces older ones on the machine. `PG_IMAGE_TAG` picks the tag: `latest` (the default) follows the newest release, a release tag such as `v2026.11.0` stays on that release. `up -d --build` builds both images from the files of your copy instead, under the same names: use it for a copy you changed yourself. Images built that way are used until the next `pull` replaces them.
* **Settings** come from the shell or from a `docker/.env` file: `PG_HTTP_PORT` (8080), `PG_DB_PASSWORD` (`pinegrap`; for anything but a trial set your own before the first start), `PG_INSTALL_STARTER` (`english_default` or `turkish_default`) and the others listed at the top of [`docker/docker-compose.yml`](docker/docker-compose.yml).
* **Your data** stays in two volumes, `pinegrap_data` (configuration, uploads, backups) and `pinegrap_db`. `docker compose -f docker/docker-compose.yml down` stops the site and keeps them; `down -v` deletes the site.
* **Updates:** the software comes from the image. Update your copy (`git pull`, or the new release files) so the compose file is the new release's, then run `docker compose -f docker/docker-compose.yml pull` and `up -d`: the containers are recreated with the new images. With `PG_IMAGE_TAG` set to a release tag, set the new tag first; with images you build yourself, run `up -d --build` instead. The database steps run from the upgrade screen the control panel opens at the next sign-in, or at once with `docker compose -f docker/docker-compose.yml exec -u www-data app php pinegrap/install/index.php automated_upgrade`. An update installed from the control panel lasts only until the containers are recreated.

---

## Updating

Updates are installed from the control panel (**Software Update**), on the Stable or Beta channel. Database changes ship as versioned upgrade steps that run on their own, so no manual SQL is needed. If an update leaves files missing, **Repair Software** restores the release files and can re-run the database steps.

What changed in each version: [pinegrap.com/changelog](https://pinegrap.com/changelog).

---

## History

Pinegrap began life as **LiveSite**, developed by Camelback Web Architects since 2001. Since 2017 it has been maintained and evolved by **Erdal Güral (Kodpen)** under the name Pinegrap; the final LiveSite update (2019) has been fully integrated. LiveSite remains available separately as a legacy version.

---

## Contributing and security

Bug reports, translations, design templates and small fixes are welcome. The core (the firewall, sign-in, payments, accounting and the visual page editor) is changed by the maintainers, and anything larger than a small fix starts as an issue, so we can agree on the approach before code is written. See [CONTRIBUTING.md](CONTRIBUTING.md) for what we accept, the setup, the definition of done and the issue conventions. Pull requests target the `development` branch. Security issues are reported privately as described in [SECURITY.md](SECURITY.md); please do not open public issues for them.

---

## License

Released under the [MIT License](license.txt).

Copyright © 2001–2019 Camelback Consulting, Inc. · © 2017–2026 Kodpen

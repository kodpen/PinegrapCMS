# Builds the new /features page body (main children) for pinegrap.com.
import html, json
E = lambda s: html.escape(s, quote=False)

NEW = '<span class="nx-cnew">New</span>'

def card(icon, title, text, new=False, dur=800):
    return ('<li class="col" data-aos="fade-up" data-aos-duration="%d" data-aos-once="true">\n'
            '<div class="pg-card%s">\n%s<i class="bi %s pg-icon" aria-hidden="true"></i>\n<h3>%s</h3>\n<p>%s</p>\n</div>\n</li>\n') % (
            dur, ' nx-card-new' if new else '', NEW + '\n' if new else '', icon, E(title), E(text))

def links(ls):
    return '<div class="pg-feat-links">\n' + ''.join(
        '<a class="theme-inverse btn-subtle btn-sm rounded-pill" href="%s" role="button">\n<i class="bi %s" aria-hidden="true"></i>\n<span>%s</span>\n</a>\n' % (h, ic, E(t))
        for h, t, ic in ls) + '</div>\n'

def head(num, kicker, sid, h2, lead, ls, new=False):
    k = ('<span class="pg-kicker">%s</span>\n' % E(kicker)) if not new else ('<span class="pg-kicker nx-kick-new"><span class="nx-new">New in 2026.11.0</span><span>%s</span></span>\n' % E(kicker))
    return ('<div class="pg-feat-head">\n<span class="pg-feat-num" aria-hidden="true">%s</span>\n%s'
            '<h2 class="text-4xl mb-4" id="%s-title">%s</h2>\n<p class="text-lg fw-light">%s</p>\n%s</div>\n') % (num, k, sid, E(h2), E(lead), links(ls))

def cards_html(cs):
    durs = [800, 1000, 1200, 1400]
    return ''.join(card(*c[:3], new=(len(c) > 3 and c[3]), dur=durs[i % 4]) for i, c in enumerate(cs))

def fx(sid, bg, num, kicker, h2, lead, ls, scene, cs, flip=False, new=False, cols=4):
    return ('<section id="%s" class="bg-body bg-gradient %s nx-fx%s" aria-labelledby="%s-title">\n<div class="container py-100">\n'
            '<div class="nx-fx-top">\n%s<div class="nx-tile nx-t-%s nx-fx-vis" data-aos="fade-up" data-aos-duration="900" data-aos-once="true">\n<div class="nx-vis" data-nx-vis="%s"></div>\n</div>\n</div>\n'
            '<ul class="row row-cols-1 md:row-cols-2 lg:row-cols-%d g-5 pg-feat-grid nx-fx-grid">\n%s</ul>\n</div>\n</section>\n') % (
            sid, bg, ' nx-fx-flip' if flip else '', sid, head(num, kicker, sid, h2, lead, ls, new), scene, scene, cols, cards_html(cs))

def classic(sid, bg, num, kicker, h2, lead, ls, cs):
    return ('<section id="%s" class="bg-body bg-gradient %s" aria-labelledby="%s-title">\n<div class="container py-100">\n<div class="row g-9">\n'
            '<div class="col-12 lg:col-4">\n%s</div>\n<div class="col-12 lg:col-8">\n<ul class="row row-cols-1 md:row-cols-2 g-5 pg-feat-grid">\n%s</ul>\n</div>\n</div>\n</div>\n</section>\n') % (
            sid, bg, sid, head(num, kicker, sid, h2, lead, ls), cards_html(cs))

BOOK = 'bi-book'
NAV = [('website', 'Website', 'bi-vector-pen'), ('canvas', 'Artifact Canvas', 'bi-image'), ('commerce', 'E-commerce', 'bi-bag'),
       ('erp', 'ERP', 'bi-receipt'), ('workspace', 'Workspace', 'bi-chat-square-text'), ('api', 'AI & API', 'bi-plug'),
       ('languages', 'Languages', 'bi-translate'), ('content', 'Content', 'bi-journal-richtext'), ('security', 'Security', 'bi-shield-lock'),
       ('operations', 'Operations', 'bi-speedometer2')]

hero = '''<section class="pg-hero text-center bg-body">
<div class="container position-relative">
<a class="pg-eyebrow nx-ann" href="/changelog#v2026-11-0">
<span class="nx-new">New</span>
<span>2026.11.0: pictures in every language, Workspace flows, eBay and Etsy</span>
<i class="bi bi-arrow-right" aria-hidden="true"></i>
</a>
<h1 class="text-6xl">Everything the site, the store and the team need. One install.</h1>
<p class="pg-hero-lead text-xl fw-light">Pinegrap is not a core plus a plugin market. Every module below ships in the same package, runs from the same panel and is updated together.</p>
<div class="pg-hero-actions">
<a href="/download" class="theme-accent btn-solid btn-lg rounded-pill" role="button">Download free</a>
<a href="https://demo.pinegrap.site" class="theme-inverse btn-outline btn-lg border-2 rounded-pill" target="_blank" role="button">Live demo</a>
</div>
<ul class="pg-hero-facts">
<li>
<i class="bi bi-boxes" aria-hidden="true"></i>
<span>One package, one panel</span>
</li>
<li>
<i class="bi bi-patch-check" aria-hidden="true"></i>
<span>MIT licence</span>
</li>
<li>
<i class="bi bi-filetype-php" aria-hidden="true"></i>
<span>PHP 7.1 – 8.6</span>
</li>
<li>
<i class="bi bi-box" aria-hidden="true"></i>
<span>No Composer, no build step</span>
</li>
</ul>
</div>
</section>
'''

index = '<section class="bg-body pb-100" aria-label="Modules at a glance">\n<div class="container">\n<ul class="pg-index">\n' + ''.join(
    '<li>\n<a href="#%s">\n<i class="bi %s pg-icon" aria-hidden="true"></i>\n<span>%s</span>\n</a>\n</li>\n' % (i, ic, E(t)) for i, t, ic in NAV) + '</ul>\n</div>\n</section>\n'

subnav = '<nav id="pg-feat-nav" class="pg-subnav" aria-label="Feature sections">\n<div class="container">\n<ul class="nav">\n' + ''.join(
    '<li class="nav-item">\n<a href="#%s" class="nav-link">%s</a>\n</li>\n' % (i, E(t)) for i, t, ic in NAV) + '</ul>\n</div>\n</nav>\n'

S = []
S.append(fx('website', 'bg-b', '01', 'Website & Visual Page Editor', 'Build the site on the site',
    'Pages are designed on a live canvas that shows them as visitors will see them. Start from a description, a template or your own HTML, and publish when you are ready.',
    [('/visual-page-editor', 'Visual Page Editor', BOOK), ('/templates', 'Design Templates', BOOK), ('/design', 'Design', BOOK)], 'code', [
    ('bi-cursor', 'A live canvas', 'Drag blocks and components onto the page, write straight into them and set their options on the side. Bootstrap 5 or a framework of your own.'),
    ('bi-stars', 'A whole site from one description', 'Describe the site in a few lines. Pinegrap plans the pages, then makes them with the menu, header, footer and theme as drafts of a new design.', True),
    ('bi-code-slash', 'Canvas and code, side by side', "Edit the page as HTML beside the canvas. The design's CSS and JS files open in the same editor, with find and replace and a console.", True),
    ('bi-grid-1x2', 'More than 50 design templates', 'A restaurant, a hotel, a law firm, online courses, a news portal and many more open as complete sites. Any design of your own can become a template too.', True),
    ('bi-palette', 'Seventeen looks, thirty-four palettes', 'A look sets corners, shadows, type and buttons. A palette works two colours into every shade, in light and dark mode. Pick both as one ready theme.'),
    ('bi-magic', 'Interactions and experiments', 'Entrance, hover and parallax effects without code. A/B experiments, and elements shown only to the audiences you choose.', True),
    ('bi-clock-history', 'History, prototypes and releases', 'Every publish is kept and can be compared or loaded back. Draft pages play as a clickable prototype, and pages can go live together as one release.', True),
    ('bi-layers', 'Shared components, live widgets', 'Edit the navbar or the footer once and every page follows. Catalog, cart, checkout and account pages are designed like any block and filled with live data.'),
    ]))
S.append(fx('canvas', 'bg-c', '02', 'Artifact Canvas', 'Pictures that speak every language',
    "Pinegrap's own image editor is built into the panel. The words inside a picture are translated with the rest of the site, and each language gets its own picture.",
    [('/artifact-canvas', 'Artifact Canvas', BOOK), ('/multilingual', 'Languages & Translation', BOOK)], 'canvas', [
    ('bi-translate', 'Pictures in every language', 'Write the banner once. Each language of the site shows the same design with its own words, drawn again from the canvas.'),
    ('bi-layers-half', 'Layers and groups', 'Layers, groups and nested groups, background removal, and redaction to hide details before a picture goes out.'),
    ('bi-play-circle', 'Animate and export', 'Animate layers on a timeline, let a layer follow an area of a video, then save as GIF, WebP or MP4.'),
    ('bi-collection', 'Ready content', 'Thirty designs to start from, text styles and font pairs, photo frames, Tabler Icons, and free photos from Unsplash and Openverse.'),
    ('bi-aspect-ratio', 'Your colours, every size', "The site's palette is in every colour field, and Resize makes the same picture in other sizes for other places."),
    ('bi-robot', 'AI apps can design too', 'Through the API and MCP, an AI app builds layers, scenes and templates on the canvas and saves the result into Files.'),
    ], flip=True, new=True, cols=3))
S.append(fx('commerce', 'bg-d', '03', 'E-commerce', 'A store that runs the whole order',
    'From the catalog to the carrier label, the store is part of the same panel as the site. No plugin, no separate subscription.',
    [('/commerce', 'Commerce', BOOK), ('/commerce-cont', 'Commerce (continued)', BOOK)], 'store', [
    ('bi-diagram-3', 'Catalog', 'Nested product groups, variant sets with price rules, per-product tax rates, inline editing and spreadsheet import.'),
    ('bi-arrow-repeat', 'Subscriptions and bundles', 'Subscriptions charged to stored cards through Stripe or iyzico, paused or cancelled by the customer. Bundles take their stock and price from their parts.', True),
    ('bi-calendar2-check', 'Bookings, tickets and courses', 'Appointments with staff hours and free slots, event tickets with waiting lists, and online courses with lessons, quizzes and certificates.', True),
    ('bi-credit-card', 'Payments in every market', "Stripe with 3-D Secure, Apple Pay and Google Pay, PayPal Checkout and iyzico. Markets keep each country's currency, rounding and prices.", True),
    ('bi-box-seam', 'Labels and live rates', 'Carrier labels through Shippo, Sendcloud and others, printed one by one or in bulk, with live shipping rates at checkout.', True),
    ('bi-shop', 'eBay, Etsy, Trendyol and n11', 'List products with their variants, keep stock and price in step, and bring marketplace orders into your own order list.', True),
    ('bi-arrow-return-left', 'Returns and refunds', 'Customers ask for a return from their account. Staff approve it, follow the goods back and refund through the payment provider.', True),
    ('bi-tags', 'Offers and product feeds', 'Campaigns, coupons, gift cards and store credit, and a daily product feed for Google Merchant Center and AI shopping assistants.', True),
    ]))
S.append(classic('erp', 'bg-e', '04', 'ERP', 'Front-office bookkeeping, built in',
    'Who owes the business money and whom it owes, which documents were issued and what the month earned. The accountant gets a pack, not a shoebox.',
    [('/erp', 'ERP', BOOK), ('/erp-cont', 'ERP (continued)', BOOK)], [
    ('bi-people', 'Current accounts', 'Customers and suppliers with tax details, opening balances, credit limits, statements and reconciliation letters; CSV import.'),
    ('bi-lightning-charge', 'Invoices that issue themselves', "Invoices, quotes and delivery notes from orders or by hand. A web order's invoice can be issued on its own once it is paid or shipped.", True),
    ('bi-send-check', 'e-Invoice and e-Archive', 'Sent through Logo İşbaşı or Paraşüt, one by one or in bulk; incoming e-invoices are matched to accounts.'),
    ('bi-buildings', 'Stock per location', 'Warehouses and shops with transfers and stock history, and a stock plan that tells when each product runs out and what to order.', True),
    ('bi-bank', 'Cash, bank and POS', 'Tills, receipts and payments, transfers, cheques and notes, bank statements, multiple currencies and a cash-flow view.'),
    ('bi-graph-up', 'Profit, VAT and Xero', "Each order's costs and net profit, EU VAT by the buyer's country with an OSS report, and paid orders sent to Xero.", True),
    ]))
S.append(fx('workspace', 'bg-a', '05', 'Workspace', 'The team talks next to the records',
    'Channels about customers and jobs, the tasks that come out of them and who does what on which day, beside the orders, contacts and invoices they are about.',
    [('/workspace', 'Workspace', BOOK), ('/workspace-cont', 'Workspace (continued)', BOOK)], 'flow', [
    ('bi-bezier2', 'Flows', 'Draw a process as boxes and arrows, publish it and run it. Tasks open one after another, and each run is followed box by box.', True),
    ('bi-table', 'Workflow tables', 'Tables with typed columns, lookups and totals from linked tables and a board view, filled from a spreadsheet and shared with a channel.', True),
    ('bi-camera-video', 'Calls and screen sharing', 'Voice and video calls in the browser for up to four people, with screen sharing and guests who join from a link.', True),
    ('bi-envelope-arrow-down', 'E-mail and WhatsApp come in', 'Mail sent to an address and WhatsApp messages from customers arrive in a channel and are answered from there.', True),
    ('bi-hash', 'Channels and records', 'Mention people with @ and records with #: an order, a contact, a product or an invoice becomes a link with its own card.'),
    ('bi-kanban', 'Tasks, board and calendar', 'Tasks with people, dates, estimates and time spent, a Planning Board and a Work Calendar. Trello boards come in with their cards.'),
    ('bi-person-badge', 'Guests without an account', 'Open a room for a customer or a supplier with a one-time or time-limited link, or share a channel to read or to write.'),
    ('bi-robot', 'Agents with limits', 'Pinegrap AI or a connected agent proposes tasks and record changes. Changes inside its allowed tier apply at once and can be undone for 7 days.', True),
    ], flip=True))
S.append(fx('api', 'bg-b', '06', 'Connections & AI', 'Open to the AI you already use',
    "Claude, ChatGPT and other AI apps work on the site through its MCP server, with a person's own permissions. Other systems connect with a key that can do exactly what you allow.",
    [('/api', 'API & Integrations', BOOK), ('/llms.txt', 'Docs for AI agents', 'bi-robot')], 'ai', [
    ('bi-plug', 'MCP server and OAuth 2.1', "AI apps sign in with OAuth 2.1 and use the site's tools with the rights of the person who connected them."),
    ('bi-boxes', 'Ready-made MCP connectors', 'GitHub, Notion, Linear, DeepWiki and others are added with one click, and any other server from its address.', True),
    ('bi-pencil', 'Write with AI', 'Pinegrap AI drafts product descriptions and page titles and descriptions. A draft goes into the field only when you use it.', True),
    ('bi-eye', 'Ready for AI search', 'llms.txt, AI crawler rules that work with the firewall, and AI visits and AI visibility in the Visitors reports.', True),
    ('bi-key', 'Keys with scopes', 'Per-key scopes and secrets, IP allow-lists and rate limits, and a request log that keeps what each key asked for.'),
    ('bi-braces', 'OpenAPI and a console', 'A complete OpenAPI description and a built-in console to try requests before you write code.'),
    ('bi-broadcast', 'Webhooks', 'Real-time events for orders, forms, the Workspace and more, delivered by the scheduled job with retries.'),
    ('bi-diagram-2', 'Integrations', 'Stripe, PayPal, iyzico, eBay, Etsy, Trendyol, n11, Xero, Paraşüt, Logo İşbaşı, MailChimp, Cloudflare and Google services, set up from the panel.'),
    ]))
S.append(classic('languages', 'bg-c', '07', 'Languages & Translation', 'One site, every language',
    'Pages built in the Visual Page Editor are served in other languages from a virtual directory: the same design, translated text, one copy of every file.',
    [('/multilingual', 'Languages & Translation', BOOK)], [
    ('bi-signpost-split', 'Language directories', '/about-us becomes /en/about-us with the same design. Menus, titles and descriptions follow; internal links stay in the language.'),
    ('bi-image', 'Pictures too', 'Words inside Artifact Canvas pictures are translated with the page, so a banner reads right in every language.', True),
    ('bi-table', 'The Translations screen', 'Coverage per page, source and translation side by side, review marks, "Approve all", CSV export and import, and a glossary.'),
    ('bi-cpu', 'Engines of your choice', 'Google Cloud Translation with your own key, the browser\'s built-in translator, Pinegrap AI, Claude or by hand. "Translate on save" keeps pages current.'),
    ('bi-bag-check', 'Shop and forms too', "Products, groups, attributes, form labels and widget texts are translated. Forms, orders and e-mails stay in the visitor's language."),
    ('bi-globe2', 'Ready for search engines', 'hreflang alternates in the sitemap, robots rules in every language directory, structured data with language addresses and search in each language.'),
    ]))
S.append(classic('content', 'bg-d', '08', 'Content & Marketing', 'Everything a content team needs every day',
    'Text is edited where it is read, files are managed like on a desktop, and campaigns, chat and visitor reports run from the same panel.',
    [('/pages', 'Pages', BOOK), ('/files', 'Files', BOOK), ('/campaigns', 'Campaigns', BOOK), ('/seo', 'SEO', BOOK)], [
    ('bi-pencil-square', 'Edit in place', 'Page, common, designer and dynamic regions are edited on the page itself, with the toolbar that the site shows to editors.'),
    ('bi-newspaper', 'Blog, galleries and comments', 'Articles, photo galleries, menus and comments with scheduled publishing and site-wide search. Mastodon users can follow the site.', True),
    ('bi-ui-checks', 'Forms and submissions', 'Custom fields and file uploads. Every answer is stored, searchable and exportable, with a summary of all answers and double opt-in.'),
    ('bi-calendar-event', 'Calendars and reservations', 'Any number of calendars, repeating events, venues shared without double bookings and reservations with sign-up forms.'),
    ('bi-folder2-open', 'A desktop-style File Manager', 'Tree view, drag and drop, quick look, image optimisation, a recycle bin, and files picked from Google Drive, OneDrive and Dropbox.'),
    ('bi-search', 'SEO built in', 'Every page and product gets an SEO score with a checklist. Redirects, a 404 log and a nightly accessibility report come with it.', True),
    ('bi-envelope-paper', 'E-mail and SMS campaigns', 'Scheduled campaigns with mail-merge variables, consent management and one-click unsubscribe, and SMS campaigns beside them.', True),
    ('bi-chat-dots', 'Visitors and live chat', 'Visitor reports with real-user page speed, and a chat bubble on every page that shows who you are talking to and where they are.'),
    ]))
S.append(classic('security', 'bg-e', '09', 'Security', 'Security is not a plugin',
    'The firewall, the bot control and the account protection come with the installation and are updated with the software.',
    [('/security', 'Security', BOOK), ('/users', 'Users', BOOK)], [
    ('bi-shield-check', 'Web application firewall', 'Signatures for SQL injection, XSS, path traversal and remote code execution; rate limits, temporary bans and IPv6-aware lists. Starts in monitor mode and fails open.'),
    ('bi-search-heart', 'A daily Security Scan', 'Files, stored content, accounts and settings are checked every day. Each finding comes with its severity, the reason and what to do.', True),
    ('bi-fingerprint', 'Passkeys and two-step sign-in', 'Authenticator codes, recovery codes and passkeys: a fingerprint, face, screen lock or security key. Two-step sign-in can be required for chosen roles.', True),
    ('bi-robot', 'Bot control', 'Search engines are verified by reverse and forward DNS, AI assistants by their published ranges; training crawlers and attack tools can be turned away.'),
    ('bi-patch-check', 'Signed updates', 'Software updates are signed and checked before they install, and file integrity is checked against the release on GitHub.', True),
    ('bi-person-lock', 'Personal data on request', 'Everything the site keeps about a person downloads as JSON and PDF, or is erased after a dry run. Every request is kept in the audit trail.', True),
    ]))
S.append(classic('operations', 'bg-a', '10', 'Operations', 'The software looks after itself',
    'When something breaks you hear it before a visitor does, and most findings come with a button that fixes them.',
    [('/system', 'System', BOOK), ('/installation', 'Installation', BOOK), ('/site-settings', 'Site Settings', BOOK)], [
    ('bi-heart-pulse', 'System Status', 'A health score and checks for backups, certificates, file integrity, firewall, database and jobs, with one-click repairs.'),
    ('bi-arrow-repeat', 'Updates and repair', 'Versioned upgrades from the panel on a Stable or Beta channel. A backup is taken before every update, and Repair Software can roll back to it.', True),
    ('bi-bell', 'Operations alerts', 'A failed backup, a stopped task, changed files or an expiring certificate are told on the panel, by e-mail and in Slack, Teams or Telegram.', True),
    ('bi-lightning', 'A built-in page cache', "Pages that look the same for every visitor are sent from the server's cache, with standard headers for a CDN in front.", True),
    ('bi-archive', 'Backups', 'A zip archive of the database and files, kept as long as you choose and copied to FTP or S3-compatible storage.'),
    ('bi-box-arrow-in-down', 'Docker and importers', 'One docker compose command starts the site. Exports from WordPress, WooCommerce, Shopify, Squarespace, Webflow and Wix can be brought in.', True),
    ]))

cta = '''<section class="bg-body bg-gradient bg-b ph-cta">
<div class="container py-100 text-center position-relative">
<h2 class="text-5xl mb-4">See it in your own browser</h2>
<p class="text-xl fw-light w-800 mx-auto mb-5">Install it on ordinary PHP hosting in minutes, or let the team that writes it set it up for you.</p>
<div class="ph-actions justify-content-center mb-4">
<a href="/download" class="theme-accent btn-solid btn-lg rounded-pill" role="button">Download free</a>
<a href="/contact#setup" class="theme-inverse btn-outline btn-lg border-2 rounded-pill" role="button">Have Kodpen set it up</a>
</div>
<p class="ph-actions justify-content-center mb-0"><a class="btn-text theme-inverse" href="/index#compare">Compare with a plugin stack</a>
<a class="btn-text theme-inverse" href="/changelog">Release notes</a>
<a class="btn-text theme-inverse" href="/introduction">Documentation</a></p>
</div>
</section>
'''
frag = hero + index + subnav + ''.join(S) + cta
open('feat-frag.html', 'w').write(frag)
# parts for one-section-at-a-time insertion
open('feat-parts.json', 'w').write(json.dumps({'hero': hero, 'index': index, 'subnav': subnav, 'sections': S, 'cta': cta}))
print(len(frag), 'chars;', frag.count('nx-cnew'), 'new badges')

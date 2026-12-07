#!/usr/bin/env python3
"""Build the 2026.11.0 article for pinegrap.com/changelog from pinegrap/changelog.txt."""
import html, re, json

lines = open('/root/sb/proto/rel/cl.txt', encoding='utf-8').read().split('\n')
L = lambda n: lines[n - 1]

AREAS = [
    ('visual-page-editor', 'Visual Page Editor'),
    ('artifact-canvas', 'Artifact Canvas'),
    ('design-templates', 'Design templates'),
    ('e-commerce', 'E-commerce, bookings and courses'),
    ('payments-shipping-marketplaces', 'Payments, shipping and marketplaces'),
    ('erp', 'ERP (bookkeeping)'),
    ('workspace', 'Workspace'),
    ('flows-and-tables', 'Workspace flows and tables'),
    ('connected-apps-ai-api', 'Connected apps, AI and the API'),
    ('sign-in-security', 'Sign-in, accounts and security'),
    ('seo-visitors-marketing', 'SEO, visitors and marketing'),
    ('control-panel-operations', 'Control panel and operations'),
    ('fixes-security-database', 'Fixes, security and database'),
]

# (changelog line, area, title, own text or None = text after the first colon)
E = [
    # Visual Page Editor
    (210, 'visual-page-editor', 'A whole site from one description', None),
    (21, 'visual-page-editor', 'A code editor beside the canvas', None),
    (73, 'visual-page-editor', 'Emmet in the code editor', 'Emmet abbreviations expand with Ctrl+E or Cmd+E.'),
    (224, 'visual-page-editor', 'Ready themes', None),
    (32, 'visual-page-editor', 'Revision history and scheduled pages', None),
    (61, 'visual-page-editor', 'Interactions', None),
    (54, 'visual-page-editor', 'Clickable prototypes', None),
    (197, 'visual-page-editor', 'Comments on prototypes', None),
    (None, 'visual-page-editor', 'Release bundles', 'Pages are published together at a set time as one release bundle, and a bundle can be taken back as a whole. A prototype link can share the preview of a bundle.'),
    (119, 'visual-page-editor', 'A/B experiments and audience conditions', 'Designed pages run A/B experiments, and elements can be shown to chosen audiences.'),
    (30, 'visual-page-editor', 'Responsive images', None),
    (205, 'visual-page-editor', 'Background layers', 'Colour, gradient (linear, radial, conic, palette stops) and picture layers, in order.'),
    (174, 'visual-page-editor', 'A Video item', None),
    (116, 'visual-page-editor', 'Smarter forms', 'Forms in the visual designer get conditional fields, several steps and a payment step.'),
    (42, 'visual-page-editor', 'Address filters for record lists', None),
    (78, 'visual-page-editor', 'Parts anywhere', None),
    (51, 'visual-page-editor', 'A Comments widget', None),
    (87, 'visual-page-editor', 'A Google Reviews widget', 'It shows the business\'s Google rating and up to five reviews.'),
    (68, 'visual-page-editor', 'The order form widget', 'The order form is a system widget in the visual page editor.'),
    (83, 'visual-page-editor', 'Layout starters for system widgets', 'The widget gallery offers layout starters for system widgets.'),
    (56, 'visual-page-editor', 'Conditions on system widget elements', 'The elements of system widgets can be shown by a value or by the row\'s position.'),
    (171, 'visual-page-editor', 'Drawings for looks, blocks and components', 'Looks, blocks and components come with a drawing and a description.'),
    (221, 'visual-page-editor', 'A Console in the Page Design Studio', None),
    (66, 'visual-page-editor', 'Classic page styles in the visual designer', None),
    (113, 'visual-page-editor', 'Move classic styles in bulk', 'Classic styles move to the visual designer in bulk, with a readiness report and a dry run.'),
    (65, 'visual-page-editor', 'Classic form layouts to design elements', 'A converter turns a classic custom form layout into design elements.'),
    (179, 'visual-page-editor', 'Bootstrap 5.3.8 class names', 'The custom layouts of the page types and the built-in templates use Bootstrap 5.3.8 class names on pages of a Bootstrap 5.3.8 design.'),

    # Artifact Canvas
    (92, 'artifact-canvas', 'Pinegrap\'s own image editor', 'The Artifact Canvas replaces the bundled third-party editor. It is built into Pinegrap, and animated layers are saved as GIF.'),
    (193, 'artifact-canvas', 'Pictures in every language', 'The texts in an Artifact Canvas picture are translated with the site, and each language gets its own picture, drawn from the canvas.'),
    (212, 'artifact-canvas', 'Ready content', None),
    (199, 'artifact-canvas', 'Layer groups', 'Group, Ungroup and nested groups.'),
    (191, 'artifact-canvas', 'Follow in the Animate tool', 'A layer moves with an area chosen on a video.'),
    (185, 'artifact-canvas', 'The Workspace canvas as one thing', None),
    (182, 'artifact-canvas', 'Agent design on the canvas', 'Through the API, MCP and the assistants\' tools: an SVG taken apart into layers, layer writes, sizes and scenes, templates, server-side drawing where Imagick is available, and saving into Files.'),
    (186, 'artifact-canvas', 'Charts on canvases', 'Workspace canvases draw charts from data, by the drawing guide.'),

    # E-commerce, bookings and courses
    (39, 'e-commerce', 'Customer returns', None),
    (85, 'e-commerce', 'Subscriptions', 'The store charges subscriptions through iyzico\'s and Stripe\'s stored cards. Customers renew, change the card, pause and cancel from My Account, staff pause, resume or cancel them on a Subscriptions screen, and price changes are told to the customer 14 days before they are charged.'),
    (72, 'e-commerce', 'Product bundles', None),
    (214, 'e-commerce', 'Markets', None),
    (89, 'e-commerce', 'Cart quotes', None),
    (31, 'e-commerce', 'Product feeds for shopping platforms and AI assistants', None),
    (82, 'e-commerce', 'Google Merchant Center', None),
    (40, 'e-commerce', 'Verified-buyer reviews', None),
    (99, 'e-commerce', 'Product questions', None),
    (53, 'e-commerce', 'Wishlist', None),
    (55, 'e-commerce', 'Back-in-stock notices', None),
    (123, 'e-commerce', 'Store credit', None),
    (67, 'e-commerce', 'A reference price beside discounts', 'Catalog widgets and catalog pages show the lowest price of the last 30 or 10 days, or the compare-at price, beside a discounted price.'),
    (None, 'e-commerce', 'Pre-orders', 'A product can be sold before it is in stock, with the date it ships from.'),
    (None, 'e-commerce', 'Messages to left carts', 'The store writes to customers who left a cart and counts the carts that came back.'),
    (27, 'e-commerce', 'Checkout legal documents', 'The pre-information form and the distance sales contract are part of checkout: the customer accepts both before ordering, and the copy they accepted is kept with the order.'),
    (58, 'e-commerce', 'Order SMS messages', 'Order received, shipped and delivered messages with editable templates, sent through Netgsm, İleti Merkezi or Twilio.'),
    (69, 'e-commerce', 'Cash-on-delivery code by SMS', 'Checkout sends a confirmation code by SMS for cash-on-delivery orders.'),
    (215, 'e-commerce', 'Mark as shipped', '"Mark as shipped" is on the order screen, and the order screens say whether the customer gets the shipping e-mail.'),
    (62, 'e-commerce', 'Guest shipment tracking', 'Guests follow a shipment with the order number and the billing e-mail.'),
    (97, 'e-commerce', 'Address autocomplete', 'Checkout, account and panel address forms complete addresses with Google Places, Mapbox or Photon, behind the site\'s own endpoint.'),
    (173, 'e-commerce', 'The order report as a dashboard', 'The order report gets a chart, a settings drawer and ready reports.'),
    (122, 'e-commerce', 'Appointment booking', 'Services and staff hours, free time slots on designed pages, confirmations and reminders.'),
    (None, 'e-commerce', 'Event tickets and waiting lists', 'An event product makes tickets of its own and keeps a waiting list for each date.'),
    (198, 'e-commerce', 'Course progress', None),
    (None, 'e-commerce', 'Walk-in queue', 'Places, desks and numbered tickets for customers who come in without an appointment.'),
    (None, 'e-commerce', 'Satisfaction surveys', 'Customers answer satisfaction surveys, and the answers add up to monthly and yearly figures.'),
    (None, 'e-commerce', 'Volunteer programmes', 'Programmes with shifts and places per role, volunteer sign-ups and documents, and the hours volunteers worked.'),

    # Payments, shipping and marketplaces
    (41, 'payments-shipping-marketplaces', 'Stripe card payments with 3-D Secure', None),
    (206, 'payments-shipping-marketplaces', 'More payment methods through Stripe', 'iDEAL, Bancontact, EPS, Przelewy24, Klarna and Afterpay / Clearpay, each behind its own switch.'),
    (None, 'payments-shipping-marketplaces', 'PayPal Checkout', 'PayPal Checkout joins the order payment methods.'),
    (76, 'payments-shipping-marketplaces', 'PayTR payments', None),
    (75, 'payments-shipping-marketplaces', 'Orders completed by the payment service', 'An order is completed from the payment service\'s message when the visitor does not come back from the payment page.'),
    (79, 'payments-shipping-marketplaces', 'Carrier labels', 'Labels through Geliver, Basit Kargo, Kargonomi, Aras Kargo, Shippo and Sendcloud (US and European carriers): create, print, cancel and return labels from the order and in bulk, request a carrier pickup for them, follow their parcel statuses and declare the customs data of parcels sent abroad.'),
    (166, 'payments-shipping-marketplaces', 'Live shipping rates', 'Checkout shows live rates for shipping methods linked to a carrier label service (Geliver, Sendcloud, Shippo).'),
    (209, 'payments-shipping-marketplaces', 'Selling on eBay', None),
    (213, 'payments-shipping-marketplaces', 'Selling on Etsy', None),
    (38, 'payments-shipping-marketplaces', 'Trendyol', None),
    (60, 'payments-shipping-marketplaces', 'Bulk product matching for n11', 'Marketplace products are matched in bulk, with suggestions and pictures.'),
    (None, 'payments-shipping-marketplaces', 'Marketplace prices by rules', 'A marketplace account can price its listings by rules, above a profit floor.'),

    # ERP
    (34, 'erp', 'Automatic invoices for web orders', None),
    (115, 'erp', 'Stock per location', 'Warehouses and shops with transfers, stock history and pickup at a location.'),
    (None, 'erp', 'Stock planning', 'A daily stock record and a stock plan that tells when each product runs out and what to order, with each supplier\'s lead time.'),
    (None, 'erp', 'Supplier feeds', 'A supplier\'s price and stock list is read as a feed, and an order\'s cost can come from it.'),
    (None, 'erp', 'Order costs and net profit', 'Accounting records each order\'s costs and its net profit.'),
    (207, 'erp', 'EU VAT by country and an OSS report', 'The EU\'s standard VAT rate is applied by the buyer\'s country, with a one-stop-shop (OSS) report.'),
    (208, 'erp', 'Xero sync', None),
    (204, 'erp', 'Paraşüt from its Developer Portal', 'Paraşüt connects with a client from its Developer Portal.'),

    # Workspace
    (202, 'workspace', 'Voice and video calls', None),
    (70, 'workspace', 'Incoming e-mail', None),
    (178, 'workspace', 'An E-mails screen', None),
    (None, 'workspace', 'WhatsApp in the Workspace', 'WhatsApp messages from customers come into the Workspace and are answered from there.'),
    (177, 'workspace', 'Live pages in channels', None),
    (219, 'workspace', 'Trello board import', None),
    (None, 'workspace', 'Board columns, labels and task fields', 'A channel keeps board columns of its own, each tied to a task status, labels for the team and for each channel, task fields of its own, and cover pictures on Board cards. A board can be shared by a read-only link.'),
    (22, 'workspace', 'Edit records from the Workspace', "A record's fields (product, stock, order, contact, current account, product group, offer, event) are edited, and products and product groups created, from the Workspace record drawer. The /price, /stock and /product commands work in channels, with the change kept in the channel as a decision, and the external API runs channel commands too (POST /workspace/commands/run)."),
    (64, 'workspace', 'Create products from the Workspace', None),
    (192, 'workspace', 'Channel commands', 'Commands for what has a button: reminders, a recap, approvals, updates, check-ins, flows and records.'),
    (159, 'workspace', 'Risk tiers for agents', None),
    (187, 'workspace', 'Agent and person cards', 'Workspace channels show cards for agents and people, with the agent\'s role, state and reported plan usage.'),
    (200, 'workspace', 'An Activity tab for channels', None),
    (201, 'workspace', 'A live conversation timeline', 'A live timeline of the conversation sits beside a channel\'s tabs.'),
    (160, 'workspace', 'GitHub in channels', None),
    (203, 'workspace', 'Share links for agent channels', None),
    (102, 'workspace', 'Voice answers', None),
    (188, 'workspace', 'Message references', None),
    (189, 'workspace', 'Link previews', None),
    (167, 'workspace', 'Channel export', None),
    (220, 'workspace', 'Channel tables', None),
    (158, 'workspace', 'Note groups and locks', None),
    (23, 'workspace', 'Notes in and out', None),
    (80, 'workspace', 'Notion and OneNote pages as notes', 'Notion pages come in through the Notion MCP connector and OneNote pages through a connected Microsoft account.'),
    (218, 'workspace', 'Word files from notes', None),
    (28, 'workspace', 'Word and Excel files', 'The file manager and the Workspace preview Word and Excel files, and the cells of an Excel file and the paragraphs of a Word file can be edited there. A file from the file manager is sent to a Workspace channel, or picked from the writing box.'),
    (88, 'workspace', 'A redrawn Workspace menu and one inbox', 'The Workspace list in the main menu has one search field, the places, one Channels section with its groups and the Workspace\'s tools as tiles. The bell is the panel\'s one inbox, with filters for the site\'s notices and the Workspace, and the runs of a flow folded into one line.'),

    # Flows and tables
    (52, 'flows-and-tables', 'Workspace Flows', None),
    (180, 'flows-and-tables', 'Automation flows without the Workspace', None),
    (184, 'flows-and-tables', 'Quick setup for flows', None),
    (126, 'flows-and-tables', 'A Pinegrap AI box', None),
    (223, 'flows-and-tables', 'Complete with an assistant', None),
    (74, 'flows-and-tables', 'MCP tool boxes', 'A flow runs a connected server\'s read-only tool and passes its answer on.'),
    (165, 'flows-and-tables', 'Read rows of a table', None),
    (77, 'flows-and-tables', 'Workflow tables', None),
    (169, 'flows-and-tables', 'A query bar for workflow tables', None),
    (168, 'flows-and-tables', 'A bin for workflow tables', None),

    # Connected apps, AI and the API
    (50, 'connected-apps-ai-api', 'Ready-made MCP connectors', None),
    (29, 'connected-apps-ai-api', 'Write with AI', None),
    (194, 'connected-apps-ai-api', 'Automation platform connections', None),
    (105, 'connected-apps-ai-api', 'Counter sales through the API', 'POST /orders makes a counter sale with stock, invoice and payment, as on the Add Local Order screen.'),
    (118, 'connected-apps-ai-api', 'User accounts in the API', 'The external API creates, changes and deletes user accounts under users:write.'),

    # Sign-in, accounts and security
    (None, 'sign-in-security', 'Security Scan', 'A daily scan reads the site\'s files, stored content, accounts and settings, and lists each finding with its severity, the reason and what to do. A file can be put in quarantine or the finding ignored from the panel, and AI apps can read the findings through MCP.'),
    (45, 'sign-in-security', 'Passkeys', None),
    (176, 'sign-in-security', 'Signed software updates', 'Software updates are signed, and a new license check shows the license type and its site rights.'),
    (37, 'sign-in-security', 'Personal data export and erasure', None),
    (46, 'sign-in-security', 'Cloudflare Turnstile and hCaptcha', 'Optional CAPTCHA providers beside the built-in question: the answer is checked with the provider when a form is sent, and a form is refused while the provider cannot check it.'),
    (None, 'sign-in-security', 'Form limits and StopForumSpam', 'A form can limit how many submissions it takes per visitor address, e-mail address and e-mail domain, with a StopForumSpam switch.'),

    # SEO, visitors and marketing
    (117, 'seo-visitors-marketing', 'The Visitors overview', None),
    (103, 'seo-visitors-marketing', 'Real-user page speed and AI visibility', 'Visitors shows page speed figures from real visitors and an AI visibility view.'),
    (36, 'seo-visitors-marketing', 'AI crawler rules and llms.txt', 'The site\'s robots.txt can say how AI tools may use the site and ask the crawlers you do not allow to stay away, in step with the firewall, and the site can publish llms.txt, a short guide to its pages for AI tools.'),
    (35, 'seo-visitors-marketing', 'Redirects and a 404 log', None),
    (120, 'seo-visitors-marketing', 'ActivityPub', None),
    (57, 'seo-visitors-marketing', 'Accessibility report', None),
    (86, 'seo-visitors-marketing', 'Google Analytics on the dashboard', None),
    (195, 'seo-visitors-marketing', 'Visitor notifications', None),
    (59, 'seo-visitors-marketing', 'Marketing SMS', None),
    (47, 'seo-visitors-marketing', 'Double opt-in for forms', None),
    (121, 'seo-visitors-marketing', 'Contact groups filled by rules', 'Orders, visits, consent, membership and fields decide who is in a group.'),
    (101, 'seo-visitors-marketing', 'Bounces, complaints and sending health', 'Bounces and complaints are handled, mail can go out through API transports, and a card shows the health of the sending domain.'),
    (None, 'seo-visitors-marketing', 'Ad conversion events', 'Each ad conversion event is recorded for sending to the ad platforms.'),

    # Control panel and operations
    (217, 'control-panel-operations', 'PHP 8.6', None),
    (110, 'control-panel-operations', 'Importers from other platforms', 'Exports from WordPress, WooCommerce, Shopify, Squarespace, Webflow and Wix are brought into the site.'),
    (25, 'control-panel-operations', 'A backup before every update', None),
    (24, 'control-panel-operations', 'Operations alerts', None),
    (96, 'control-panel-operations', 'Alerts in Slack, Microsoft Teams and Telegram', 'Operations alerts and chosen Workspace events can be sent to Slack, Microsoft Teams and Telegram.'),
    (26, 'control-panel-operations', 'Maintenance mode and a health address', 'Visitors see a maintenance page while staff see the site, and uptime monitors get a health address.'),
    (48, 'control-panel-operations', 'A built-in page cache', None),
    (81, 'control-panel-operations', 'Prefetch of menu links', 'Published pages prefetch their menu links with Speculation Rules, with a switch in Settings › Features.'),
    (100, 'control-panel-operations', 'S3-compatible object storage', 'Backups and uploaded files can be kept in S3-compatible object storage.'),
    (33, 'control-panel-operations', 'Docker setup', None),
    (216, 'control-panel-operations', 'A first day for new sites', None),
    (164, 'control-panel-operations', 'A new dashboard', None),
    (124, 'control-panel-operations', 'The new Pinegrap logo', None),
    (125, 'control-panel-operations', 'Live previews of templates and designs', None),
    (175, 'control-panel-operations', 'The notification drawer', None),
    (90, 'control-panel-operations', 'A regrouped Site Settings', None),
    (183, 'control-panel-operations', 'One picker for files, pictures and pages', 'Every screen, the rich text editor and the visual designer choose a file, a picture or a page in one dialog with a folder tree, pictures or a list, search, sort and upload, and fields that search as you type, with Browse beside them.'),
    (181, 'control-panel-operations', 'Every item in the picker', None),
    (84, 'control-panel-operations', 'Files from Google Drive, OneDrive and Dropbox', 'The Upload File screen picks files from Google Drive, OneDrive and Dropbox; the server downloads them and stores them through the normal upload rules.'),
    (71, 'control-panel-operations', 'One date and time picker', None),
    (222, 'control-panel-operations', 'A Summary tab for Submitted Forms', None),
    (190, 'control-panel-operations', 'Content review', None),
    (196, 'control-panel-operations', 'Export to Excel', 'Panel lists export to Excel beside CSV.'),
    (None, 'control-panel-operations', 'Units of measure', 'The site keeps its units (kilograms and centimetres, or pounds and inches) for the panel\'s weight and size boxes.'),
    (211, 'control-panel-operations', 'German in the control panel', 'The control panel is available in German, beside English and Turkish.'),
    (63, 'control-panel-operations', 'Bootstrap 6 in the control panel', 'The control panel moves to Bootstrap 6.'),
]

TEMPLATE_AREA = 'design-templates'
FIXES = [
    ('fix', 'Many bug fixes', 'Many smaller bugs across the control panel and the site were fixed.'),
    ('security', 'Security fixes', 'Various security fixes.'),
    ('database', 'New tables and columns', 'New tables and columns are added for the features above, among them checkout legal documents, price history, carrier labels and returns, cart quotes, subscriptions, text and WhatsApp messages, page revisions and release bundles, passkeys, the Security Scan, Workspace flows, notes, mailboxes, calls and workflow tables, bookings, courses, stock at each location, markets and ActivityPub. The update adds them itself, after the backup it takes before every update.'),
]

TYPE = {
    'feature': ('is-feature', 'bi-stars', 'Feature'),
    'fix': ('is-fix', 'bi-wrench', 'Fix'),
    'security': ('is-security', 'bi-shield-check', 'Security'),
    'database': ('is-database', 'bi-database', 'Database'),
}

def after_colon(n):
    t = re.sub(r'^\[\w+\]\s*', '', L(n)).strip()
    if ':' not in t:
        raise SystemExit('no colon on line %d: %s' % (n, t))
    rest = t.split(':', 1)[1].strip()
    return rest

def sentence(t):
    t = t.strip()
    t = t[0].upper() + t[1:]
    if not t.endswith(('.', '!', '?')):
        t += '.'
    return t

def esc(t):
    return html.escape(t, quote=False)

def entry(kind, title, text):
    cls, icon, label = TYPE[kind]
    p = '<p>%s</p>' % esc(text) if text else ''
    return ('<li class="pg-rel-entry" data-types="%s"><div class="pg-rel-tags"><span class="pg-rel-type %s">'
            '<i class="bi %s" aria-hidden="true"></i><span>%s</span></span></div><h4>%s</h4>%s</li>'
            % (kind, cls, icon, label, esc(title), p))

used = set()
by_area = {k: [] for k, _ in AREAS}
for n, area, title, own in E:
    if n is not None:
        if n in used:
            raise SystemExit('line used twice: %d' % n)
        used.add(n)
        assert L(n).startswith('[NEW]'), n
    text = own if own else sentence(after_colon(n))
    by_area[area].append(entry('feature', title, sentence(text)))

# design templates
tpl_lines = [i + 1 for i, l in enumerate(lines) if 'design template' in l and l.startswith('[NEW]')]
for n in tpl_lines:
    used.add(n)
    m = re.search(r'Added (?:the|a) (.+?) design template', L(n))
    name = m.group(1)
    rest = after_colon(n) if ':' in L(n) else ''
    if n == 91:
        rest = 'with online booking'
    by_area[TEMPLATE_AREA].append(entry('feature', name, sentence(rest) if rest else ''))
# App Studio blocks go with the templates
used.add(170)
by_area[TEMPLATE_AREA].append(entry('feature', 'App Studio blocks', 'The App Studio block family, and a new home for the Mobile App Developer template.'))

for kind, title, text in FIXES:
    by_area['fixes-security-database'].append(entry(kind, title, text))

# check every [NEW] line is used, except the two cut-off lines
skip = {104, 172}
missing = [i + 1 for i, l in enumerate(lines) if l.startswith('[NEW]') and (i + 1) not in used and (i + 1) not in skip]
if missing:
    raise SystemExit('unused lines: %s' % missing)

V = 'v2026-11-0'
counts = {'feature': 0, 'fix': 0, 'security': 0, 'database': 0}
for a in by_area.values():
    for li in a:
        counts[re.search(r'data-types="(\w+)"', li).group(1)] += 1
total = sum(counts.values())
n_tpl = len(tpl_lines)

summary = ('The largest Pinegrap release so far. The Visual Page Editor gains a code editor beside the canvas, revision history, '
           'interactions, clickable prototypes and a whole site made from one description, and the Artifact Canvas, Pinegrap\'s own '
           'image editor, translates the words inside pictures with the site. The store sells on Trendyol, eBay and Etsy, prints '
           'carrier labels, takes returns, subscriptions and bundles, and the ERP invoices web orders by itself. The Workspace draws '
           'processes as flows, keeps workflow tables, reads e-mail and holds voice and video calls. AI apps get ready-made MCP '
           'connectors and Write with AI. Passkeys, a daily Security Scan, a backup before every update and PHP 8.6 round it off, '
           'and %d new design templates start sites from a bakery to a city hall.' % n_tpl)
highlights = [
    'A whole site from one description, and the code beside the canvas',
    'Artifact Canvas: pictures translated into every language of the site',
    'Selling on Trendyol, eBay and Etsy, carrier labels, returns and subscriptions',
    'Workspace flows, workflow tables, e-mail and voice and video calls',
    'Ready-made MCP connectors and Write with AI',
    'Passkeys, a daily Security Scan and a backup before every update',
    'PHP 7.1 to 8.6, and %d new design templates' % n_tpl,
]

out = []
out.append('<article class="pg-rel-version" id="%s">' % V)
out.append('<header class="pg-rel-head"><div class="d-flex flex-wrap align-items-center gap-3 mb-3">'
           '<span class="pg-tag nx-soon">Coming soon</span><span class="pg-muted">Release date to be announced · %d changes</span></div>'
           '<h2 class="pg-rel-num" id="%s-title">2026.11.0</h2><p class="text-lg fw-light">%s</p><ul class="pg-rel-hl">%s</ul></header>'
           % (total, V, esc(summary), ''.join('<li><i class="bi bi-check2" aria-hidden="true"></i><span>%s</span></li>' % esc(h) for h in highlights)))
for key, name in AREAS:
    items = by_area[key]
    extra = ' nx-rel-tpl' if key == TEMPLATE_AREA else ''
    out.append('<div class="pg-rel-area"><h3 class="pg-rel-area-title" id="%s-%s">%s <span class="pg-muted">%d</span></h3>'
               '<ul class="pg-rel-list%s">%s</ul></div>' % (V, key, esc(name), len(items), extra, ''.join(items)))
out.append('</article>')
open('/root/sb/proto/rel/v2026-11-0.html', 'w', encoding='utf-8').write(''.join(out))
json.dump({'counts': counts, 'total': total, 'templates': n_tpl,
           'areas': {k: len(v) for k, v in by_area.items()}}, open('/root/sb/proto/rel/stats.json', 'w'), indent=1)
print(json.dumps({'counts': counts, 'total': total, 'templates': n_tpl, 'areas': {k: len(v) for k, v in by_area.items()}}, indent=1))

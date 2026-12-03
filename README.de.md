<p align="center">
  <img src=".github/readme/mascot.webp" width="128" height="128" alt="Pinegrap-Maskottchen: ein Astronauten-Eichhörnchen">
</p>

# Pinegrap CMS

[English](README.md) | [Türkçe](README.tr.md) | **Deutsch**

![PHP-Version](https://img.shields.io/badge/PHP-7.1%20--%208.6-777BB4?style=flat-square&logo=php)
![Datenbank](https://img.shields.io/badge/MySQL%205.7%2B%20%7C%20MariaDB%2010.2%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Lizenz](https://img.shields.io/badge/License-MIT-green?style=flat-square)
![Status](https://img.shields.io/badge/Status-Active%20Development-success?style=flat-square)

Pinegrap ist eine quelloffene All-in-one-Website-Plattform in PHP. Eine Website mit eigenem Design, ein Online-Shop, Buchhaltung (ERP), ein Team-Arbeitsbereich und eine externe API leben in einer Codebasis, und eine neue Website ist mit einer fertigen Designvorlage in wenigen Minuten online. Ein eingebauter MCP-Server lässt KI-Apps wie Claude und ChatGPT mit den eigenen Rechten einer Person an der Website arbeiten.

Pinegrap ist aus LiveSite hervorgegangen und wird seit 2017 von Kodpen entwickelt. Es läuft überall, wo PHP läuft, vom geteilten cPanel-Konto bis zum eigenen IIS-Server, ohne Composer-Schritt, ohne Build-Pipeline und ohne externen Dienst, der eingerichtet werden muss.

<p align="center">
  <img src=".github/readme/editor.webp" width="100%" alt="The visual page editor with the Online Store template open: the page tree on the left, the hero block selected on the canvas, its options on the right">
</p>

---

## Links

| | |
|---|---|
| **Website** | [pinegrap.com](https://pinegrap.com) |
| **Funktionen** | [pinegrap.com/features](https://pinegrap.com/features) |
| **Dokumentation** | [pinegrap.com/introduction](https://pinegrap.com/introduction) |
| **Änderungsprotokoll** | [pinegrap.com/changelog](https://pinegrap.com/changelog) |
| **Live-Demo** | [demo.pinegrap.site](https://demo.pinegrap.site) |

---

## Demo ausprobieren

[demo.pinegrap.site](https://demo.pinegrap.site) ist eine **Demo-Installation** von Pinegrap für alle, die es vor der Installation ausprobieren möchten: Website ansehen, das Control Panel öffnen und mit dem visuellen Editor eine Seite bauen. Bitte dort keine echten persönlichen Daten oder Zahlungsdaten eingeben.

---

## Was steckt drin?

Ein kurzer Überblick über die wichtigsten Teile; die vollständige Liste steht auf [pinegrap.com/features](https://pinegrap.com/features).

### Page Design Studio und Artifact Canvas

Die Website visuell bauen und ihre Bilder, Animationen, Videos und Präsentationen im selben Panel erstellen.

* **Page Design Studio:** Seiten per Drag-and-drop auf Bootstrap 5 oder eigenem CSS, mit Looks und Farbpaletten, Hintergrundebenen (Farbe, Verläufe und Bilder), gemeinsamen Komponenten, Interaktionen (Einblendeffekte, Hover und Klick, Sticky, Parallax), Video-Heros und responsiven Bildern, die als AVIF oder WebP in der Breite gesendet werden, die jeder Bildschirm braucht. Ein Code-Editor neben der Arbeitsfläche öffnet das HTML der Seite und die CSS- und JS-Dateien des Designs, mit Emmet sowie Suchen und Ersetzen.
* **Sorgfältig veröffentlichen:** Entwürfe, ein Versionsverlauf, der jede frühere Veröffentlichung mit der Seite vergleicht und wiederherstellt, ein Zeitpunkt für Online- und Offline-Gang, A/B-Tests, Inhalte für ausgewählte Zielgruppen und klickbare Prototypen, die per Link geteilt werden und auf denen Prüfer Kommentare an die Seiten heften.
* **Schnell starten:** die Website in wenigen Worten beschreiben, und Pinegrap plant die Seiten und erstellt sie mit Menü, Kopf- und Fußbereich und Theme als Entwurf eines Designs. Oder eine von mehr als 50 Designvorlagen wählen (Online Store, Restaurant, Hotel, Klinik, Kanzlei, Nachrichtenportal, Online-Kurse und viele mehr), jede mit Live-Vorschau, oder ein HTML-/ZIP-Design oder einen Export aus WordPress, WooCommerce oder Shopify importieren.
* **Artifact Canvas:** der eigene, von Grund auf geschriebene Bildeditor von Pinegrap, überall dort, wo ein Bild bearbeitet wird. Foto- und Vektorwerkzeuge, Ebenen und Gruppen, Hintergrund entfernen, Schwärzen, das einen Bereich verpixelt, verwischt oder abdeckt, SVG öffnen und speichern, dreißig fertige Designs, Textstile und Schriftpaare, Icons und Fotos von Unsplash und Openverse; ein Design wird mit einem Klick auf andere Größen gebracht.
* **Animation, Video und Folien:** Ebenen, die auf einer Zeitleiste animiert werden, Bewegungen, die durch Ziehen einer Ebene bei laufender Zeit aufgenommen werden, eine Ebene, die einem Bereich eines Videos folgt, sowie Musik und Töne. Das Ergebnis wird als GIF, animiertes WebP, APNG, MP4 oder WebM gespeichert; Szenen werden als PowerPoint-Präsentation (.pptx) gespeichert.
* **Bilder in jeder Sprache:** die Texte in einem Artifact-Canvas-Bild werden mit der Website übersetzt, und die Seite jeder Sprache zeigt ihr eigenes Bild, neu gezeichnet mit den übersetzten Texten.
* **Dateien:** ein Dateimanager mit Vorschau für Word-, Excel- und PowerPoint-Dateien (Word- und Excel-Dateien lassen sich auch bearbeiten), eine Auswahl für Dateien, Bilder und Seiten auf jeder Ansicht, Dateien direkt aus Google Drive, OneDrive und Dropbox und S3-kompatibler Speicher.

### E-Commerce und ERP

Im eigenen Shop und auf Marktplätzen verkaufen und die Buchhaltung in derselben Datenbank führen.

* **Katalog:** Varianten, Bundles aus anderen Produkten, Bestand pro Lager und Filiale, der niedrigste frühere Preis neben einem Rabatt, Produktfragen, Bewertungen verifizierter Käufer, Wunschlisten und E-Mails, wenn ein Artikel wieder vorrätig ist.
* **Verkauf:** Kampagnen, Gutscheine, Geschenkkarten und Guthaben, Abonnements über gespeicherte Karten, Warenkorb-Angebote per Link, Märkte mit Währung, Rundung und festen Preisen des Käufers sowie der EU-Mehrwertsteuersatz nach Land des Käufers mit One-Stop-Shop-Bericht (OSS).
* **Zahlungen:** Stripe (Karten mit 3-D Secure, Apple Pay, Google Pay, iDEAL, Bancontact, EPS, Przelewy24, Klarna, Afterpay / Clearpay), PayPal, iyzico und PayTR sowie eine Kassenansicht für den Laden.
* **Versand und Retouren:** Versandetiketten über Shippo, Sendcloud und weitere Dienste, Abholungen und Zolldaten, Live-Versandkosten an der Kasse, Sendungsverfolgung für Gäste und Kundenretouren mit Erstattung über den Zahlungsanbieter.
* **Marktplätze und Feeds:** Verkauf auf eBay, Etsy, Trendyol und n11 mit abgeglichenem Bestand, Preisen und Bestellungen sowie tägliche Produkt-Feeds für Google Merchant Center und KI-Einkaufsassistenten.
* **ERP:** Kunden- und Lieferantenkonten, Rechnungen, Angebote, Lieferscheine, Bestellungen beim Lieferanten, Lager, Kasse und Bank sowie Berichte. Webbestellungen werden von selbst in Rechnung gestellt, sobald sie bezahlt oder versandt sind; Xero-Synchronisierung; E-Rechnung / E-Archiv über Logo İşbaşı oder Paraşüt.

### Arbeitsbereich

Hier arbeiten das Team und seine KI-Agenten gemeinsam an der Website.

* **Kanäle und Aufgaben:** Teamkanäle mit Aufgaben, Entscheidungen und Dateien, ein Planungsboard, ein Kalender, Freigaben, Zeiterfassung, Gasträume für Kunden und Befehle wie `/price` und `/stock`, die einen Datensatz aus dem Kanal heraus ändern.
* **Anrufe und E-Mail:** Sprach- und Videoanrufe für bis zu vier Personen mit Bildschirmfreigabe, Gäste treten über einen Link bei; Postfächer, die eingehende E-Mails in einen Kanal bringen, und eine E-Mail-Ansicht zum Antworten und Weiterleiten.
* **Notizen:** persönliche und geteilte Notizgruppen mit PIN-Sperre, Seiten aus Notion und OneNote sowie Notizen, die aus Obsidian, Notion, Joplin oder Bear übernommen und als Markdown exportiert werden.
* **Tabellen und Abläufe:** Workflow-Tabellen mit typisierten Spalten, Verweisen, Summen und Board-Ansicht; Abläufe, die als Kästen und Pfeile auf einer Fläche gezeichnet werden, mit Schleifen, Pinegrap-AI-Schritten und MCP-Werkzeugschritten, Kasten für Kasten verfolgt, während sie laufen.
* **Agenten:** Pinegrap AI, Claude oder eigene Agenten antworten in Kanälen, übernehmen Aufgaben und bauen Live-Seiten und Canvases, die an die Tabellen gebunden sind. Jeder Agent arbeitet in seiner erlaubten Risikostufe, und seine Änderungen lassen sich 7 Tage lang rückgängig machen.

### Verbindungen und KI-Integrationen

Offen für die KI-Apps und Dienste, die Sie schon nutzen.

* **MCP-Server und OAuth 2.1:** Claude, ChatGPT und andere KI-Apps verbinden sich mit den eigenen Rechten einer Person mit der Website und arbeiten mit Hunderten von Werkzeugen für Seiten, Shop, ERP und Arbeitsbereich.
* **Externe API:** Schlüssel mit Berechtigungen, eine OpenAPI-Beschreibung, Webhooks und fertige Verbindungen für Automatisierungsplattformen, mit Ereignis-Abonnements, die im Panel angelegt werden.
* **Verbundene Dienste:** Google- und Microsoft-Konten für E-Mail und für Backups in Google Drive, OneDrive oder Dropbox; Google Analytics, Search Console und Merchant Center; Slack, Microsoft Teams und Telegram für Warnungen; GitHub, Notion, Linear und weitere MCP-Server, die mit einem Klick zum Arbeitsbereich hinzugefügt werden; Adress-Autovervollständigung, Cloudflare Turnstile und hCaptcha, SMS-Anbieter, MailChimp und Cloudflare.
* **KI im Produkt:** Mit KI schreiben entwirft Produktbeschreibungen sowie Seitentitel und -beschreibungen mit Pinegrap AI oder der eigenen KI des Browsers; Assistenten beantworten Sprachnachrichten mit Sprache; die Website veröffentlicht llms.txt und legt Regeln für KI-Crawler fest; die Besucheransicht zeigt, welche KI-Crawler die Website lesen und welche Besuche KI-Assistenten schicken.

### Außerdem

* **Inhalte:** Seiten, Blog, Fotogalerien, Menüs, Kommentare, Formulare mit bedingten Feldern, Schritten und einem Zahlungsschritt, Double-Opt-in, Kalender mit Reservierungen, Terminbuchung, Online-Kurse mit Fortschritt und Zertifikaten, Websitesuche, Prüftermine für Seiten, ein Papierkorb und Beiträge, denen man aus Mastodon und dem Fediverse folgen kann.
* **Mehrsprachige Websites:** Seiten, Shop, Formulare, E-Mails und die Texte in Bildern in weiteren Sprachen unter einem Präfix wie `/en/`, eine Übersetzungsansicht mit mehreren Übersetzungsdiensten und automatische Sprachweiterleitung.
* **Anmeldung, Sicherheit und Datenschutz:** Anmeldung mit Google, Microsoft oder Apple, Zwei-Schritt-Anmeldung und Passkeys, Rollen, eine eingebaute Web Application Firewall mit Bot-Kontrolle, Ratenbegrenzung, Länderbeschränkung und Sicherheits-Headern, signierte Software-Updates sowie Export und Löschung personenbezogener Daten für DSGVO-Anfragen.
* **Betrieb:** eine Besucherübersicht mit Seitengeschwindigkeit echter Nutzer, ein SEO-Score, ein nächtlicher Barrierefreiheitsbericht (WCAG 2.2), ein eingebauter Seiten-Cache, Weiterleitungen mit 404-Protokoll, Betriebswarnungen, Systemstatus mit Reparaturen per Klick, geplante Backups mit entfernten Kopien und ein Backup vor jedem Update sowie ein Wartungsmodus.
* **Control Panel:** Englisch, Türkisch und Deutsch, als App installierbar, ein Dashboard, das jede Person selbst anordnet, und eine „?“-Schaltfläche auf jeder Ansicht, die deren Dokumentation auf pinegrap.com öffnet.

### Stolz monolithisch

* **Kein Composer, keine Build-Pipeline, kein `node_modules`.** Dateien hochladen, Installer ausführen, fertig.
* **Eine Codebasis, ein Deployment.** Alles wird zusammen ausgeliefert und über versionierte Upgrade-Schritte zusammen aktualisiert.
* **Läuft, wo PHP läuft.** Eine Codebasis mit Produktionsgeschichte bis 2001, die sich wenn nötig noch per einfachem FTP ausrollen lässt.

---

## Screenshots

<table>
  <tr>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/dashboard-dark.webp">
        <img src=".github/readme/dashboard-light.webp" alt="The dashboard: today's orders and visits, goals, System Status and a Connect Claude card">
      </picture>
      <p align="center"><sub>Dashboard: die Zahlen des Tages, Ziele und Systemstatus</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/workspace-dark.webp">
        <img src=".github/readme/workspace-light.webp" alt="Workspace: a team channel with a checklist, mentions, and tabs for decisions, tasks and files">
      </picture>
      <p align="center"><sub>Arbeitsbereich: Teamkanäle mit Aufgaben, Entscheidungen und Dateien</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/store.webp" alt="A store home page made from the Online Store template: search, category menu, campaign blocks and categories">
      <p align="center"><sub>Ein Shop aus der Vorlage Online Store</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/orders-dark.webp">
        <img src=".github/readme/orders-light.webp" alt="The orders screen: sales totals, a top-products chart, payment methods and the order list">
      </picture>
      <p align="center"><sub>Bestellungen mit Umsatzdiagrammen und Filtern</sub></p>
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
<p align="center"><sub>Auf dem Smartphone: der Shop, seine Produkte, das Dashboard und der Arbeitsbereich</sub></p>

---

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard-visitor-map.webp" alt="The dashboard: the day&#039;s figures, a visitor map, goals and the latest orders">
      <p align="center"><sub>Dashboard mit Besucherkarte</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/agent-chat.webp" alt="Claude answering a question from the team in a Workspace channel">
      <p align="center"><sub>Claude in einem Kanal</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-dashboard.webp" alt="The ERP overview: receivables, payables, the month&#039;s sales and profit, cash and bank, aging">
      <p align="center"><sub>ERP: Kasse, Bank und Forderungen</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-invoices.webp" alt="The invoice list: number, dates, account, status and the amount still due">
      <p align="center"><sub>ERP-Rechnungen</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-calendar.webp" alt="The Workspace calendar: the month&#039;s tasks, plan items and each person&#039;s load">
      <p align="center"><sub>Kalender im Arbeitsbereich</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-board.webp" alt="The planning board: each team member&#039;s week and how full it is">
      <p align="center"><sub>Planungsboard</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/automation-flow.webp" alt="An automation flow: a time trigger, a low-stock condition and a notification">
      <p align="center"><sub>Automatisierungsabläufe</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/connections.webp" alt="The Connections screen: outside services the site works with and their state">
      <p align="center"><sub>Verbindungen</sub></p>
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

## Systemanforderungen

| | |
|---|---|
| **PHP** | 7.1 bis 8.6. Jede Änderung wird auf PHP 7.1 und 8.6 getestet. Für eine Live-Website eine PHP-Version verwenden, die noch Sicherheitsupdates erhält. |
| **Datenbank** | MySQL 5.7 oder neuer oder MariaDB 10.2 oder neuer (der Installer lehnt MySQL 5.6 und MariaDB 10.1 ab) |
| **Webserver** | Apache oder LiteSpeed mit `mod_rewrite`, Microsoft IIS mit URL Rewrite oder nginx |
| **PHP-Erweiterungen** | `mysqli`, `mbstring`, `openssl`, `curl`; GD oder Imagick für Bilder; `zip` für Updates, Backups und Importe |
| **Schreibzugriff** | `pinegrap/data/` für Konfiguration, Backups und temporäre Dateien; der ganze Ordner `pinegrap/` für Updates aus dem Control Panel |

---

## Installation

### 1. Dateien holen

**Download Assistant (am schnellsten):** [`download_assistant.php`](download_assistant.php) in das Web-Root hochladen, `https://your-domain.com/download_assistant.php` öffnen und auf **Install** klicken. Er lädt das neueste stabile Paket herunter, entpackt es nach `pinegrap/` und öffnet den Installationsassistenten.

**Von GitHub:** die neueste Version unter [GitHub Releases](https://github.com/kodpen/PinegrapCMS/releases) herunterladen oder das Repository klonen und die Dateien in das Document Root (oder einen Unterordner) hochladen. Der Branch `main` enthält veröffentlichte Versionen; laufende Arbeit landet auf `development`.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
```

### 2. Installationsassistent ausführen

1. Eine leere MySQL-/MariaDB-Datenbank und einen Benutzer mit allen Rechten darauf anlegen.
2. `https://your-domain.com/pinegrap/install/` öffnen und den sechs Schritten folgen: Quelle (die Startwebsite oder eine Wiederherstellung aus einem Backup auf dem Server oder einer ZIP-Datei), Sprache des Control Panels, Design der Website (die Startwebsite oder eine Designvorlage), Datenbank, der erste Administrator und die Installation.
3. Der Installer legt die Tabellen an, schreibt `pinegrap/data/config.php` mit einem erzeugten Verschlüsselungsschlüssel und schreibt die Webserver-Regeln: `.htaccess` für Apache, `web.config` für IIS oder `nginx.conf.sample` zum Kopieren in den nginx-Serverblock.

### 3. Den allgemeinen Job planen (empfohlen)

```cron
* * * * * php /path/to/pinegrap/job.php
```

Eine geplante Aufgabe genügt. Unter **Settings › General › Cron Jobs** die Option **Run Cron Jobs Automatically** einschalten und die Jobs wählen, die der allgemeine Job nacheinander ausführen soll: E-Mail-Kampagnen, Webhook-Zustellung, Suchindex, SEO-Prüfungen, Backups und weitere. Dieselbe Karte zeigt den genauen Befehl für jeden Job, falls getrennte Zeitpläne gewünscht sind (unter Windows mit der Aufgabenplanung).

---

## Mit Docker ausprobieren

Der Ordner [`docker/`](docker/) enthält einen Docker-Compose-Stack: nginx, PHP-FPM, den allgemeinen Job und MariaDB 10.11, jeweils in einem eigenen Container. Das ist der schnellste Weg, Pinegrap auf dem eigenen Rechner auszuprobieren, und kann eine Website auf einem selbst verwalteten Server betreiben; die Installation oben bleibt der Hauptweg.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
cd PinegrapCMS
docker compose -f docker/docker-compose.yml up -d
```

`http://localhost:8080/pinegrap/install/` öffnen und den Installationsassistenten ausführen. Im Datenbankschritt `db` als **Database Hostname** eingeben; Datenbankname, Benutzername und Passwort sind jeweils `pinegrap` (oder die Werte aus `PG_DB_NAME`, `PG_DB_USER` und `PG_DB_PASSWORD`).

**Ohne Assistent:** den ersten Administrator vor dem ersten Start angeben, dann wird die Startwebsite automatisch installiert:

```bash
PG_INSTALL_ADMIN_EMAIL=you@example.com PG_INSTALL_ADMIN_PASSWORD='choose a long one' \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

Die Website ist dann unter `http://localhost:8080/` erreichbar, ihr Control Panel unter `http://localhost:8080/pinegrap/`.

* **Images:** ohne `--build` verwendet Compose die zu jeder Version veröffentlichten Images `ghcr.io/kodpen/pinegrap-app` und `ghcr.io/kodpen/pinegrap-web`. Fehlen sie auf dem Rechner, werden sie geladen; nur wenn das nicht geht, werden sie aus den Dateien der eigenen Kopie gebaut. `docker compose -f docker/docker-compose.yml pull` lädt sie vorab und ersetzt ältere. `PG_IMAGE_TAG` wählt das Tag: `latest` (Standard) folgt der neuesten Version, ein Versions-Tag wie `v2026.11.0` bleibt bei dieser Version. `up -d --build` baut beide Images stattdessen aus den Dateien der eigenen Kopie, für eine selbst geänderte Kopie. So gebaute Images werden genutzt, bis das nächste `pull` sie ersetzt.
* **Einstellungen** kommen aus der Shell oder aus einer Datei `docker/.env`: `PG_HTTP_PORT` (8080), `PG_DB_PASSWORD` (`pinegrap`; außer für einen Test vor dem ersten Start ein eigenes setzen), `PG_INSTALL_STARTER` (`english_default` oder `turkish_default`) und die weiteren oben in [`docker/docker-compose.yml`](docker/docker-compose.yml) aufgeführten.
* **Die Daten** bleiben in zwei Volumes, `pinegrap_data` (Konfiguration, Uploads, Backups) und `pinegrap_db`. `docker compose -f docker/docker-compose.yml down` hält die Website an und behält sie; `down -v` löscht die Website.
* **Updates:** die Software kommt aus dem Image. Die eigene Kopie aktualisieren (`git pull` oder die neuen Versionsdateien), damit die Compose-Datei die der neuen Version ist, dann `docker compose -f docker/docker-compose.yml pull` und `up -d` ausführen: Die Container werden mit den neuen Images neu erstellt. Ist `PG_IMAGE_TAG` auf ein Versions-Tag gesetzt, zuerst das neue Tag setzen; bei selbst gebauten Images stattdessen `up -d --build`. Die Datenbankschritte laufen über die Upgrade-Ansicht, die das Control Panel bei der nächsten Anmeldung öffnet, oder sofort mit `docker compose -f docker/docker-compose.yml exec -u www-data app php pinegrap/install/index.php automated_upgrade`. Ein im Control Panel installiertes Update hält nur, bis die Container neu erstellt werden.

---

## Aktualisieren

Updates werden im Control Panel installiert (**Software Update**), im Kanal Stable oder Beta. Datenbankänderungen kommen als versionierte Upgrade-Schritte, die von selbst laufen; manuelles SQL ist nicht nötig. Fehlen nach einem Update Dateien, stellt **Repair Software** die Versionsdateien wieder her und kann die Datenbankschritte erneut ausführen.

Was sich in jeder Version geändert hat: [pinegrap.com/changelog](https://pinegrap.com/changelog).

---

## Geschichte

Pinegrap begann als **LiveSite**, seit 2001 von Camelback Web Architects entwickelt. Seit 2017 wird es von **Erdal Güral (Kodpen)** unter dem Namen Pinegrap gepflegt und weiterentwickelt; das letzte LiveSite-Update (2019) ist vollständig integriert. LiveSite bleibt als Legacy-Version separat verfügbar.

---

## Mitwirken und Sicherheit

Fehlerberichte, Übersetzungen, Designvorlagen und kleine Korrekturen sind willkommen. Der Kern (Firewall, Anmeldung, Zahlungen, Buchhaltung und der visuelle Seiteneditor) wird von den Maintainern geändert, und alles, was größer als eine kleine Korrektur ist, beginnt als Issue, damit wir uns auf den Ansatz einigen, bevor Code geschrieben wird. [CONTRIBUTING.md](CONTRIBUTING.md) beschreibt, was wir annehmen, die Einrichtung, die Definition of Done und die Issue-Konventionen. Pull Requests gehen an den Branch `development`. Sicherheitsprobleme werden vertraulich gemeldet, wie in [SECURITY.md](SECURITY.md) beschrieben; bitte dafür keine öffentlichen Issues eröffnen.

---

## Lizenz

Veröffentlicht unter der [MIT-Lizenz](license.txt).

Copyright © 2001–2019 Camelback Consulting, Inc. · © 2017–2026 Kodpen

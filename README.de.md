<p align="center">
  <img src=".github/readme/logo.webp" width="440" height="111" alt="Pinegrap: das Astronauten-Eichhörnchen in seinem Weltraumfenster und der Schriftzug Pinegrap">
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

<p align="center">
  <a href="https://youtu.be/iNKmNeI_vMo">Pinegrap in 85 Sekunden ansehen</a> ·
  <a href="https://youtu.be/FMUcJ0iMRPk">So ist Pinegrap aufgebaut (15 Minuten)</a> ·
  <a href="https://youtu.be/xpqrF2ETD6k">Pinegrap AI bei der Arbeit</a>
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
| **Videos** | [pinegrap.com/media](https://pinegrap.com/media) |

---

## Demo ausprobieren

[demo.pinegrap.site](https://demo.pinegrap.site) ist eine **Demo-Installation** von Pinegrap für alle, die es vor der Installation ausprobieren möchten: Website ansehen, das Control Panel öffnen und mit dem visuellen Editor eine Seite bauen. Bitte dort keine echten persönlichen Daten oder Zahlungsdaten eingeben.

---

## Was steckt drin?

Ein kurzer Überblick; die vollständige Liste steht auf [pinegrap.com/features](https://pinegrap.com/features).

### Visueller Seiteneditor und Design Canvas

* **Visueller Seiteneditor:** Seiten per Drag-and-drop mit Bootstrap 5 oder eigenem CSS, Looks und Farbpaletten, gemeinsame Komponenten, Entwürfe und Versionsverlauf, ein Code-Editor neben der Arbeitsfläche, responsive Bilder als AVIF oder WebP, Interaktionen und klickbare Prototypen, die per Link geteilt werden.
* **Designvorlagen:** mehr als 50 fertige Designs (Online Store, Restaurant, Hotel, Klinik, Kanzlei, Nachrichtenportal, Online-Kurse und viele mehr) zur Auswahl bei der Einrichtung, jedes mit Live-Vorschau, dazu HTML-/ZIP-Import und Importer für Exporte aus WordPress, WooCommerce und Shopify.
* **Design Canvas:** der eigene Bildeditor von Pinegrap, überall dort, wo ein Bild bearbeitet wird: Ebenen und Gruppen, fertige Designs, Textstile und Fotorahmen, Animation als GIF und Bilder, die zusammen mit der Website übersetzt werden.
* **Dateien:** ein Dateimanager mit Word- und Excel-Vorschau, eine Auswahl für Dateien, Bilder und Seiten auf jeder Ansicht und Dateien direkt aus Google Drive, OneDrive und Dropbox.

### E-Commerce und ERP

* **Shop:** ein Katalog mit Varianten und Bundles, Kampagnen, Gutscheine, Geschenkkarten und Guthaben, Abonnements, Wunschlisten, Bewertungen verifizierter Käufer und Retouren; Märkte in der Währung des Käufers und EU-Mehrwertsteuer mit One-Stop-Shop-Bericht (OSS).
* **Zahlung und Versand:** Stripe (Karte, Apple Pay, Google Pay, iDEAL, Klarna und weitere), PayPal, iyzico und PayTR; Versandetiketten und Live-Versandkosten, Lagerbestand pro Standort und eine Kassenansicht.
* **Vertriebskanäle:** Produkt-Feeds für Google Merchant Center und KI-Einkaufsassistenten sowie Verkauf auf eBay, Etsy, Trendyol und n11.
* **ERP:** Kunden- und Lieferantenkonten, Rechnungen, Angebote, Lieferscheine, Bestellungen beim Lieferanten, Lager, Kasse und Bank, Berichte, automatische Rechnungen für Webbestellungen, Xero-Synchronisierung sowie E-Rechnung / E-Archiv über Logo İşbaşı oder Paraşüt.

### Arbeitsbereich

* **Teamarbeit:** Kanäle, Aufgaben, ein Planungsboard, ein Kalender, Notizen, Gasträume, Freigaben, Zeiterfassung und geplante Aktionen.
* **Gespräche und E-Mail:** Sprach- und Videoanrufe mit Bildschirmfreigabe und eingehende E-Mails, die in einem Kanal ankommen.
* **Automatisierung:** Workflow-Tabellen, Abläufe, die als Kästen und Pfeile auf einer Fläche gezeichnet werden, und Live-Seiten und Canvases in Kanälen.
* **Agenten:** Pinegrap AI, Claude oder eigene Agenten helfen in Kanälen und Aufgaben, jeder innerhalb der Änderungen, die er machen darf.

### Verbindungen und KI-Integrationen

* **MCP-Server und OAuth 2.1:** KI-Apps wie Claude und ChatGPT verbinden sich mit den eigenen Rechten einer Person mit der Website und arbeiten mit Hunderten von Werkzeugen.
* **Externe API:** Schlüssel mit Berechtigungen, eine OpenAPI-Beschreibung, Webhooks und Verbindungen für Automatisierungsplattformen.
* **Verbundene Dienste:** Google- und Microsoft-Konten für E-Mail und Backups, Google Analytics und Search Console, Slack, Microsoft Teams und Telegram für Warnungen, S3-kompatibler Speicher, MailChimp und Cloudflare; entfernte MCP-Server wie Notion, Linear und GitHub werden mit einem Klick zum Arbeitsbereich hinzugefügt.
* **KI im Produkt:** Mit KI schreiben für Produkt- und Seitentexte, eine ganze Website als Entwurf aus einer Beschreibung, llms.txt und Regeln für KI-Crawler sowie eine KI-Sichtbarkeitsansicht unter Besucher.

### Außerdem

* **Inhalte:** Seiten, Blog, Fotogalerien, Menüs, Kommentare, Formulare mit bedingten Feldern, Schritten und einem Zahlungsschritt, Kalender mit Reservierungen, Terminbuchung, Websitesuche und ein Papierkorb.
* **Mehrsprachige Websites:** Seiten, Shop, Formulare und E-Mails in weiteren Sprachen unter einem Präfix wie `/en/`, eine Übersetzungsansicht mit mehreren Übersetzungsdiensten und automatische Sprachweiterleitung.
* **Anmeldung und Sicherheit:** Anmeldung mit Google, Microsoft oder Apple, Zwei-Schritt-Anmeldung und Passkeys, Rollen, signierte Software-Updates, Export und Löschung personenbezogener Daten für DSGVO-Anfragen und eine eingebaute Web Application Firewall mit Bot-Kontrolle, Ratenbegrenzung, Länderbeschränkung und Sicherheits-Headern.
* **Betrieb:** eine Besucherübersicht mit Seitengeschwindigkeit echter Nutzer, ein SEO-Score und ein nächtlicher Barrierefreiheitsbericht (WCAG 2.2); ein eingebauter Seiten-Cache; Systemstatus mit Reparaturen per Klick; geplante Backups mit entfernten Kopien und ein Backup vor jedem Update; ein Wartungsmodus; Updates aus dem Control Panel.
* **Control Panel:** Englisch, Türkisch, Deutsch, Spanisch und Französisch, als App installierbar, mit einem Dashboard, das jede Person selbst anordnet, und einer „?“-Schaltfläche auf jeder Ansicht, die deren Dokumentation auf pinegrap.com öffnet.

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
2. `https://your-domain.com/pinegrap/install/` öffnen und den fünf Schritten folgen: **Sprache** (die Sprache des Control Panels sowie eine neue Website oder ein Backup vom Server oder aus einer ZIP-Datei), **Datenbank**, **Administrator** (das erste Konto), **Design** (die Startwebsite oder eine Designvorlage; bei einem Backup entfällt der Schritt) und **Zusammenfassung**, die die Installation startet.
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

`http://localhost:8080/pinegrap/install/` öffnen und den Installationsassistenten ausführen. Im Datenbankschritt `db` als **Datenbankserver** eingeben; Datenbankname, Benutzername und Passwort sind jeweils `pinegrap` (oder die Werte aus `PG_DB_NAME`, `PG_DB_USER` und `PG_DB_PASSWORD`).

**Ohne Assistent:** den ersten Administrator vor dem ersten Start angeben, dann wird die Startwebsite automatisch installiert:

```bash
PG_INSTALL_ADMIN_EMAIL=you@example.com PG_INSTALL_ADMIN_PASSWORD='<Ihr Passwort>' \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

Das Passwort braucht mindestens 10 Zeichen, darunter einen Großbuchstaben, zwei Ziffern und ein Sonderzeichen; mit einem schwächeren wird nichts installiert, und das Protokoll sagt es.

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

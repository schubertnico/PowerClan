# PowerClan 2.4

![Version](https://img.shields.io/badge/version-2.4-0a4ea4?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![Tests](https://img.shields.io/badge/tests-500%20passing-brightgreen?style=flat-square)
![Coverage](https://img.shields.io/badge/coverage-85%25-brightgreen?style=flat-square)
![License](https://img.shields.io/badge/license-MIT-yellow?style=flat-square)
![PHPStan](https://img.shields.io/badge/PHPStan-level%208-1abc9c?style=flat-square)
![CI](https://img.shields.io/github/actions/workflow/status/schubertnico/PowerClan/ci.yml?branch=main&style=flat-square&label=CI)

Ein PHP/MySQL-basiertes Clan-Portal-Management-System: Clanseite mit News,
Mitgliedern und Clanwars sowie ein Adminbereich zur Pflege.

**Version:** 2.4 (PHP 8.4 · Bootstrap 5.3)
**Lizenz:** MIT
**Repository:** <https://github.com/schubertnico/PowerClan>
**Projektseite:** <https://www.powerscripts.org/projects-4.html>

> **Video-Anleitungen:** Auf der Projektseite
> <https://www.powerscripts.org/projects-4.html> gibt es Video-Anleitungen zu
> PowerClan.

---

## Schnellstart (Docker)

```bash
# 1. Repository klonen
git clone https://github.com/schubertnico/PowerClan.git
cd PowerClan

# 2. Docker-Container starten (Web, MySQL, phpMyAdmin, Mailpit)
docker compose -f .docker/docker-compose.yml up -d

# 3. Installer im Browser aufrufen und die vier Schritte durchgehen
#    http://localhost:8086/install.php
#    Datenbankserver: db  /  Port: 3306  /  Datenbank: powerclan_v2.0
#    Benutzer: powerclan  /  Passwort: powerclan_secure_2024
#    Der Datenbank-Container spielt powerclan.sql beim ersten Start ein.
#    In Schritt 1 deshalb „Vorhandene PowerClan-Tabellen löschen und neu
#    anlegen“ anhaken.

# 4. Im Adminbereich mit der E-Mail-Adresse und dem Passwort aus Schritt 3
#    anmelden
#    http://localhost:8086/admin/

# Mails, etwa Zugangsdaten neuer Mitglieder, landen in Mailpit:
#    http://localhost:8034
```

---

## Inhaltsverzeichnis

- [Funktionen](#funktionen)
- [Systemanforderungen](#systemanforderungen)
- [Installation](#installation)
  - [Mit dem Installer (empfohlen)](#mit-dem-installer-empfohlen)
  - [Mit Docker](#mit-docker)
  - [Manuelle Installation mit powerclan.sql](#manuelle-installation-mit-powerclansql)
- [Update von 2.x auf 2.4](#update-von-2x-auf-24)
- [Konfiguration](#konfiguration)
- [Nutzung](#nutzung)
- [Sicherheitsfunktionen](#sicherheitsfunktionen)
- [Datenschutz](#datenschutz)
- [Entwicklung](#entwicklung)
- [Changelog](#changelog)
- [Dokumentation](#dokumentation)
- [Kontakt & Impressum](#kontakt--impressum)
- [Lizenz](#lizenz)

---

## Funktionen

- **Startseite** – neueste News, Karte „Nächste Clanwars“ (Termine ohne
  Ergebnis) und Karte „Neueste Clanwars“ (gespielte Clanwars mit Ergebnis)
- **Mitglieder** – Liste und Profile mit Aufgabe, echtem Namen, Alter,
  Discord, Homepage, Hardware, Info und Bild; die E-Mail-Adresse erscheint nur,
  wenn das Mitglied es erlaubt
- **News** – BB-Codes `[b]`, `[i]`, `[u]`, `[url]`, `[email]` mit Knöpfen im
  Editor; der Autor ist mit seinem Mitgliederprofil verlinkt
- **Clanwars** – Gegner, Liga aus einer eigenen Liste, Datum und Uhrzeit, bis
  zu drei Maps mit Ergebnis (eigene:gegnerische Runden, zum Beispiel `13:11`),
  Bericht und Screenshots (JPG, PNG, WebP) im selben Formular
- **Ergebnisse und Statistik** – eine Regel für Startseite, Liste, Statistik
  und Adminbereich: Termin, Gewonnen, Unentschieden oder Verloren
- **Rechte** – je Bereich (News, Clanwars, Mitglieder) anlegen, bearbeiten,
  löschen sowie Superadmin; das Menü im Adminbereich zeigt nur erlaubte
  Funktionen
- **Zugangsdaten per Mail** – neue Mitglieder bekommen ein Passwort und einen
  Link in den Adminbereich (UTF-8); scheitert der Versand, zeigt PowerClan das
  Passwort einmalig an
- **Eigenes Profil** – E-Mail-Adresse und Passwort lassen sich nur mit dem
  aktuellen Passwort ändern
- **Konfiguration im Browser** – Clandaten, Absender-Adresse, Ligen, Anzahl
  der Einträge auf der Startseite, Header- und Footer-Datei
- **Installer in vier Schritten** und **update.php** für Installationen ab 2.0
- **Deutsche Oberfläche**, Bootstrap 5.3 lokal unter `assets/bootstrap-5.3.3/`
  (kein CDN), responsive, kontrastreich (WCAG AA), sichtbarer Fokus, Skip-Link
- **Sicherheitsfunktionen** – siehe [Sicherheitsfunktionen](#sicherheitsfunktionen)

---

## Systemanforderungen

| Komponente  | Version  | Hinweis                                                |
| ----------- | -------- | ------------------------------------------------------ |
| PHP         | 8.4+     | Mit den Erweiterungen `mysqli` und `mbstring`          |
| MySQL       | 8.0+     | Oder MariaDB 10.6+                                     |
| Schreibrechte | –      | PowerClan-Ordner (für `config.inc.php` und `install.lock`), `images/wars/` (Screenshots) |
| Composer    | 2.x      | Nur für Entwicklung und Tests                          |
| Docker      | 24.x     | Optional                                               |

---

## Installation

### Mit dem Installer (empfohlen)

1. Alle Dateien per FTP in einen Ordner auf dem Webspace laden.
2. Beim Hoster eine MySQL-Datenbank anlegen und die Zugangsdaten notieren.
3. `install.php` im Browser aufrufen, zum Beispiel
   `https://www.mein-clan.de/powerclan/install.php`. Die Startseite prüft die
   Voraussetzungen (PHP-Version, Erweiterungen, Schreibrechte).
4. Die vier Schritte durchgehen:

| Schritt | Inhalt |
| ------- | ------ |
| 1. Datenbank | Datenbankserver, Port, Datenbankname, Benutzername und Passwort. Der Installer prüft die Verbindung und ob der Benutzer Tabellen anlegen darf. Gibt es schon PowerClan-Tabellen, muss das Löschen ausdrücklich bestätigt werden – für bestehende Installationen gibt es `update.php`. |
| 2. Clan | Clanname, Clantag (höchstens 10 Zeichen) und Adresse der Clanseite. Die Adresse wird aus der aufgerufenen URL vorgeschlagen. |
| 3. Superadmin | Nickname, E-Mail-Adresse und ein **eigenes Passwort** mit Wiederholung (mindestens 8 Zeichen, kein Leerzeichen am Anfang oder Ende). Mit „PowerClan installieren“ legt der Installer die Tabellen aus `powerclan.sql` (utf8mb4), die Konfiguration, den Superadmin, `config.inc.php` und `install.lock` an. |
| 4. Fertig | Hinweis „install.php jetzt löschen“ mit einem Knopf, der die Datei löscht. Fehlen dafür die Schreibrechte, meldet der Installer das; dann `install.php` per FTP löschen. |

5. Im Adminbereich (`/admin/`) mit der E-Mail-Adresse und dem Passwort aus
   Schritt 3 anmelden.

Hinweise:

- `install.lock` sperrt den Installer nach dem Lauf. Sicher ist aber nur eine
  gelöschte `install.php`.
- Liegt schon eine `config.inc.php` im Ordner, startet der Installer nicht und
  verweist auf `update.php`. Für eine Neuinstallation zuerst `config.inc.php`
  (und gegebenenfalls `install.lock`) löschen.
- Der Installer verschickt seit 2.4 kein Zufallspasswort mehr per Mail.

### Mit Docker

```bash
git clone https://github.com/schubertnico/PowerClan.git
cd PowerClan
docker compose -f .docker/docker-compose.yml up -d

# Status prüfen (alle Container sollen 'healthy' sein)
docker compose -f .docker/docker-compose.yml ps
```

**Ports & Dienste:**

| Service        | Container             | Port | URL                        |
| -------------- | --------------------- | ---- | -------------------------- |
| Web (PHP 8.4)  | `powerclan_web`       | 8086 | <http://localhost:8086>    |
| MySQL 8.0      | `powerclan_db`        | 3316 | `localhost:3316`           |
| phpMyAdmin     | `powerclan_phpmyadmin`| 8089 | <http://localhost:8089>    |
| Mailpit (SMTP) | `powerclan_mailpit`   | 1034 | `localhost:1034`           |
| Mailpit (UI)   | `powerclan_mailpit`   | 8034 | <http://localhost:8034>    |

Danach <http://localhost:8086/install.php> aufrufen. In Schritt 1:
Datenbankserver `db`, Port `3306`, Datenbank `powerclan_v2.0`, Benutzer
`powerclan`, Passwort `powerclan_secure_2024`. Weil der Datenbank-Container
`powerclan.sql` beim ersten Start einspielt, „Vorhandene PowerClan-Tabellen
löschen und neu anlegen“ anhaken. Mails des Systems zeigt Mailpit unter
<http://localhost:8034>.

### Manuelle Installation mit powerclan.sql

Ohne Installer, etwa wenn der Webserver keine Dateien schreiben darf:

1. Alle Dateien hochladen und beim Hoster eine Datenbank anlegen.
2. `powerclan.sql` einspielen, zum Beispiel in phpMyAdmin über „Importieren“.
   Die Datei löscht vorhandene PowerClan-Tabellen (`DROP TABLE`) und legt alle
   Tabellen neu an.
3. `config.inc.php.example` als `config.inc.php` speichern und die
   Zugangsdaten der Datenbank eintragen:

   ```php
   $mysql = [
       'host' => 'localhost',
       'user' => 'dein_benutzer',
       'password' => 'dein_passwort',
       'database' => 'powerclan',
       'port' => 3306,
   ];
   ```

4. `install.php` und `update.php` vom Server löschen.
5. Im Adminbereich mit dem Standard-Admin anmelden:
   E-Mail-Adresse `admin@example.com`, Passwort `admin123`.
6. **Sofort** unter „Mein Profil“ eigene E-Mail-Adresse und eigenes Passwort
   eintragen (dafür ist das aktuelle Passwort `admin123` nötig). Der
   Standard-Admin ist öffentlich bekannt und darf nicht so bleiben.
7. Unter „Konfiguration“ Clanname, Clantag, Adresse der Clanseite und
   Absender-Adresse eintragen. `powerclan.sql` lässt die Adresse leer; das
   Formular schlägt sie aus der aufgerufenen Adresse vor.

---

## Update von 2.x auf 2.4

`update.php` bringt die Datenbank einer Installation von PowerClan 2.0 bis 2.3
auf den Stand 2.4.

1. **Sicherung anlegen:** die Datenbank (zum Beispiel in phpMyAdmin über
   „Exportieren“) und alle Dateien.
2. **Dateien ersetzen:** die Dateien von 2.4 hochladen und die vorhandenen
   überschreiben – **außer** `config.inc.php` und dem Ordner `images/`
   (Mitgliederbilder und Screenshots). Wer `header.pc` oder `footer.pc`
   angepasst hat, überträgt die Anpassungen danach in die neuen Dateien.
3. **update.php aufrufen:** zum Beispiel
   `https://www.mein-clan.de/powerclan/update.php`. Die Seite zeigt vorher,
   was erledigt wird.
4. **Als Superadmin bestätigen:** E-Mail-Adresse und Passwort eines
   Superadmins eingeben und „Aktualisierung starten“ klicken.
5. **Danach löschen:** Mit dem Knopf „update.php jetzt löschen“ entfernt
   PowerClan die Datei; klappt das nicht, per FTP löschen. Liegt noch eine
   `install.php` auf dem Server, ebenfalls löschen.

Was `update.php` tut:

- Es ergänzt nur: fehlende Tabellen (`pc_login_attempts`) und Spalten
  (`leagues`, `mail_from`, `discord`, `show_email`, `pw_changed`), Zeitstempel
  als `bigint` (Termine nach dem 19.01.2038), bei Installationen aus 2.0 die
  Passwortspalte auf 255 Zeichen. Gelöscht wird nichts; auch die alte
  ICQ-Spalte bleibt, wird aber nicht mehr angezeigt.
- Die Ligen der vorhandenen Clanwars übernimmt es zusammen mit der Vorgabe in
  die Konfiguration.
- Eine leere Adresse der Clanseite oder die alte Vorgabe `powerscripts.org`
  ersetzt es durch die aufgerufene Adresse.
- Fehlt `install.lock`, legt es die Datei an.
- Es lässt sich beliebig oft aufrufen. Ist nichts zu tun, meldet es „Die
  Datenbank ist bereits auf dem Stand 2.4.“
- Tabellen mit älterem Zeichensatz stellt es nicht um, weil das bei falsch
  gespeicherten Umlauten Daten verändern kann; es weist nur darauf hin.

Nach dem Update:

- Unter „Konfiguration“ die **Absender-Adresse** eintragen.
- E-Mail-Adressen der Mitglieder sind öffentlich zunächst ausgeblendet. Jedes
  Mitglied kann sie im Profil wieder einblenden (siehe [Datenschutz](#datenschutz)).

---

## Konfiguration

Die Konfiguration steht in der Datenbank und wird im Adminbereich unter
„Konfiguration“ gepflegt; nur Superadmins sehen diesen Menüpunkt.
`config.inc.php` enthält nur die Zugangsdaten der Datenbank.

| Feld | Bedeutung |
| ---- | --------- |
| Clanname | Pflichtfeld, höchstens 150 Zeichen |
| Clantag | Pflichtfeld, höchstens 10 Zeichen |
| Adresse der Clanseite | Vollständige Adresse des PowerClan-Ordners mit `http://` oder `https://`. Daraus entsteht der Link zum Adminbereich in Mails. Ist das Feld leer, schlägt das Formular die aktuelle Adresse vor. |
| **Absender-Adresse** (neu) | Von dieser Adresse verschickt PowerClan Mails. Eine Adresse der eigenen Domain verwenden, sonst landen Mails leicht im Spam. Leer: `noreply@` mit dem Namen des Servers. |
| **Ligen** (neu) | Eine Liga je Zeile, zusammen höchstens 1000 Zeichen. Diese Auswahl erscheint beim Anlegen und Bearbeiten eines Clanwars. Vorgabe: Freundschaftsspiel, Training, Liga, Turnier. Eine gespeicherte Liga, die nicht mehr in der Liste steht, bleibt beim Clanwar erhalten. |
| News auf der Startseite | 1 bis 99 |
| Clanwars auf der Startseite | 1 bis 99, gilt für „Nächste Clanwars“ und „Neueste Clanwars“ |
| Header-Datei / Footer-Datei | Dateiname im PowerClan-Ordner mit der Endung `.pc`, `.html` oder `.htm`; die Datei muss existieren, PHP-Seiten sind nicht erlaubt. Vorgabe: `header.pc` / `footer.pc`. |

Serverpfad und die früheren Farbfelder sind entfallen; die Spalten bleiben in
der Datenbank, werden aber nicht mehr genutzt.

---

## Nutzung

### Öffentliche Seiten

| Seite      | Route         | Inhalt                                                  |
| ---------- | ------------- | ------------------------------------------------------- |
| Startseite | `/index.php`  | News, „Nächste Clanwars“, „Neueste Clanwars“            |
| Mitglieder | `/member.php` | Mitgliederliste und Profile                             |
| Clanwars   | `/wars.php`   | Clanwars mit Ergebnis oder Status, Statistik, Berichte, Screenshots |

### Adminbereich

| Menüpunkt             | Route                       | Benötigtes Recht                |
| --------------------- | --------------------------- | ------------------------------- |
| Anmelden              | `/admin/`                   | Mitglied                        |
| Mein Profil           | `/admin/profile.php`        | Mitglied                        |
| News hinzufügen       | `/admin/addnews.php`        | `news_add`                      |
| News verwalten        | `/admin/choosenews.php`     | `news_edit` / `news_del`        |
| Clanwar hinzufügen    | `/admin/addwar.php`         | `wars_add`                      |
| Clanwars verwalten    | `/admin/choosewar.php`      | `wars_edit` / `wars_del`        |
| Mitglied hinzufügen   | `/admin/addmember.php`      | `member_add`                    |
| Mitglieder verwalten  | `/admin/choosemember.php`   | `member_edit` / `member_del`    |
| Konfiguration         | `/admin/editconfig.php`     | `superadmin`                    |

Rechte vergibt nur ein Superadmin (siehe [Sicherheitsfunktionen](#sicherheitsfunktionen)).

---

## Sicherheitsfunktionen

**Anmeldung und Sitzung**

- **Anmeldedrossel:** höchstens 10 Fehlversuche je IP-Adresse oder je
  E-Mail-Adresse in 15 Minuten. Danach nennt das Anmeldeformular die
  Wartezeit (HTTP 429). Die Fehlversuche stehen in der Tabelle
  `pc_login_attempts`; eine erfolgreiche Anmeldung löscht die Einträge der
  E-Mail-Adresse, Einträge älter als ein Tag werden beim nächsten
  Anmeldeversuch entfernt.
- **Leerlauf-Abmeldung** nach 120 Minuten ohne Seitenaufruf.
- **Passwortwechsel** meldet alle anderen Sitzungen des Mitglieds ab; die
  eigene Sitzung bleibt bestehen.
- **Aktuelles Passwort** ist nötig, um im Profil E-Mail-Adresse oder Passwort
  zu ändern.
- **Passwörter:** mindestens 8, höchstens 100 Zeichen, kein Leerzeichen am
  Anfang oder Ende; gespeichert mit `password_hash()`. Alte base64-Passwörter
  werden bei der Anmeldung umgestellt.
- Serverseitige Sitzungen (kein Passwort-Hash im Cookie), neue Sitzungs-ID
  bei der Anmeldung, Cookies mit `HttpOnly`, `SameSite=Lax` und unter HTTPS
  `Secure`; Abmelden nur mit Token.

**Rechte**

- Nur Superadmins sehen und vergeben Rechte. Wer Mitglieder anlegen darf
  (`member_add`), legt sie ohne Rechte an.
- Wer Mitglieder bearbeiten darf (`member_edit`), erreicht keine Superadmins
  und keine Mitglieder mit Rechten, die er selbst nicht hat. Die eigenen Daten
  ändert jeder nur im Profil.
- Das Menü zeigt nur erlaubte Funktionen; die Konfiguration nur Superadmins.

**Eingaben und Ausgaben**

- **SQL-Injection:** ausschließlich Prepared Statements
- **XSS:** Ausgaben über `e()`/`htmlspecialchars()`; BB-Codes werden nur
  paarweise umgesetzt, Links nur mit `http(s)://` bzw. gültiger E-Mail-Adresse
- **CSRF:** Token auf allen Formularen, ein Token je Sitzung, beim Anmelden
  erneuert
- **Screenshots:** nur JPG, PNG und WebP, am Dateiinhalt geprüft;
  verständliche Meldungen bei zu großen Dateien
- **Homepage-Felder** nur mit `http(s)://`
- **showpic.php** zeigt nur lokale Bilder aus `images/`
- **HTTP-Security-Header:** `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`
- **Installer und Update:** `install.lock` sperrt den Installer; beide Seiten
  bieten einen Knopf zum Löschen. `update.php` startet erst nach Anmeldung als
  Superadmin.

Details siehe [`SECURITY.md`](SECURITY.md).

**Sicherheitslücke melden:** <security@powerscripts.org>

---

## Datenschutz

- Die E-Mail-Adresse eines Mitglieds erscheint im öffentlichen Profil nur,
  wenn es „E-Mail-Adresse öffentlich im Profil zeigen“ einschaltet. Die
  Vorgabe ist aus – auch für bestehende Mitglieder nach dem Update.
- News zeigen beim Autor keinen `mailto:`-Link mehr, sondern nur den Nickname
  mit Link zum Mitgliederprofil.
- Fehlgeschlagene Anmeldungen (IP-Adresse, E-Mail-Adresse, Zeitpunkt) dienen
  nur der Drossel. Einträge, die älter als einen Tag sind, löscht PowerClan
  beim nächsten Anmeldeversuch.

---

## Entwicklung

### Qualitätssicherung

| Tool            | Version | Einstellung | Zweck                    |
| --------------- | ------- | ----------- | ------------------------ |
| **PHPStan**     | 2.x     | Level 8     | Statische Analyse        |
| **Psalm**       | 6.x     | Level 4     | Strikte Typ-Analyse      |
| **PHP-CS-Fixer**| 3.x     | PSR-12      | Code Style               |
| **PHPUnit**     | 11.x    | —           | 500 Tests (Unit/Int/Sec) |
| **Infection**   | 0.32.x  | —           | Mutation Testing         |
| **Rector**      | 2.x     | PHP 8.4     | Automatisches Refactoring|
| **PHPCS**       | 4.x     | PSR-12      | Code Sniffer             |

### Wichtige Composer-Scripts

```bash
composer install                # Entwicklungswerkzeuge installieren
composer run check              # Komplett-Check (CS + PHPStan + Psalm + Unit-Tests)
composer run phpstan            # PHPStan Level 8
composer run psalm              # Psalm Level 4
composer run test               # Alle PHPUnit-Tests
composer run test:unit          # Nur Unit-Tests
composer run test:integration   # Nur Integration-Tests
composer run test:security      # Nur Security-Tests
composer run test:coverage      # Tests mit HTML-Coverage-Report
composer run infection          # Mutation Testing (benötigt Xdebug)
composer run rector:dry         # Rector-Vorschau
composer run rector             # Rector anwenden
composer run cs-fix             # Code Style automatisch korrigieren
```

### Testsuite

```text
tests/
├── bootstrap.php             # Test-Initialisierung
├── Unit/                     # Unit-Tests (125)
│   ├── AdminFunctionsTest.php
│   ├── BBCodeTest.php
│   ├── FunctionsTest.php
│   └── ValidationTest.php
├── Integration/              # Integration-Tests mit Datenbank (314)
│   ├── IntegrationTestCase.php
│   ├── PageTestCase.php
│   ├── AdminPageTest.php
│   ├── AuthenticationTest.php
│   ├── ConfigTest.php
│   ├── FrontendPageTest.php
│   ├── FunctionsIntegrationTest.php
│   ├── MemberRightsTest.php
│   ├── MemberTest.php
│   ├── NewsTest.php
│   ├── UpdateTest.php
│   └── WarTest.php
├── Security/                 # Security-Tests (61)
│   ├── BBCodeXSSTest.php
│   ├── CSRFProtectionTest.php
│   ├── SQLInjectionTest.php
│   └── XSSProtectionTest.php
└── Fixtures/                 # Test-Fixtures
    ├── TestDatabase.php
    └── schema-2.3.sql        # Schema 2.3 für die Update-Tests
```

### CI/CD (GitHub Actions)

Bei jedem Push/PR laufen:

1. **PHP-Syntax-Check** aller `*.php`-Dateien
2. **PHPStan Level 8**
3. **Psalm Level 4**
4. **PHPUnit** mit Coverage
5. **Infection** Mutation Testing
6. **Composer Audit** (bekannte Sicherheitslücken)
7. **PHP-CS-Fixer** (Code-Style)

---

## Changelog

### Version 2.4 (Oktober 2026)

**Sicherheit:**

- BB-Codes neu umgesetzt: Links nur mit `http(s)://`, Tags nur paarweise,
  keine XSS-Lücke mehr über `[url]` und `[email]`
- Rechte: Nur Superadmins vergeben Rechte; „Mitglieder bearbeiten“ erreicht
  keine Superadmins und keine Konten mit mehr Rechten
- Anmeldedrossel serverseitig je IP-Adresse und E-Mail-Adresse (Tabelle
  `pc_login_attempts`) statt je Sitzung
- Leerlauf-Abmeldung nach 120 Minuten; Passwortwechsel meldet andere Sitzungen
  ab; aktuelles Passwort für E-Mail- und Passwortänderung
- CSRF-Token je Sitzung (mehrere Tabs funktionieren), Abmelden mit Token
- Screenshots: Typprüfung (JPG/PNG/WebP), verständliche Upload-Fehler;
  Homepage-Felder nur mit `http(s)://`; `showpic.php` nur für lokale Bilder

**Installation und Update:**

- Installer in vier Schritten (Datenbank, Clan, Superadmin, Fertig) mit
  eigenem Passwort statt Zufallspasswort per Mail
- Tabellen aus `powerclan.sql` in utf8mb4; Knopf „install.php jetzt löschen“
- Neu: `update.php` aktualisiert 2.0 bis 2.3 auf 2.4, wiederholbar und ohne
  Datenverlust, nach Bestätigung als Superadmin
- Die Version steht in `PC_VERSION` (`functions.inc.php`), nicht mehr in
  `config.inc.php`

**Funktionen:**

- Konfiguration: Absender-Adresse, eigene Ligen, Prüfung der Header- und
  Footer-Datei; Serverpfad und wirkungslose Farbfelder entfernt
- Clanwars: Datum und Uhrzeit als Felder, Prüfung der Ergebnisse, Screenshots
  im selben Formular, eine Ergebnisregel für Startseite, Liste und Statistik,
  Karte „Nächste Clanwars“; Zeitstempel als `bigint` (nach 2038)
- Mitglieder: Discord statt ICQ, E-Mail-Adresse nur auf Wunsch öffentlich,
  Aufgabe schon beim Anlegen, Mails in UTF-8 mit Link in den Adminbereich

**Oberfläche:**

- Durchgehend deutsche Begriffe (Mitglied, Clanwar, bearbeiten, Anmelden),
  Menü nach Rechten, Clanname im Adminbereich, Fehlerseiten im Layout
- Beispielbilder aus `images/wars` entfernt

**Tests:** 500 PHPUnit-Tests, PHPStan ohne Befund.

### Version 2.3 (Mai 2026)

**Bootstrap-5-Migration & Accessibility-Optimierung:**

- Komplette HTML-Ausgabe auf **Bootstrap 5.3.3** umgestellt
  (öffentliche Seiten, Admin-Bereich, Installer)
- Bootstrap **lokal** unter `assets/bootstrap-5.3.3/` ausgeliefert
  (offline-fähig, deterministisch, kein CDN-Abhängigkeit)
- Public-Layout: Navbar mit Brand + Tag-Badge, container, Cards,
  responsive Tabellen, Bootstrap-Alerts, Footer
- Admin-Layout: dunkle Topbar, Sticky-Sidebar mit Sektionsgruppierung
  (News / Clanwars / Member / Konfiguration), Card-basierte Login-Form,
  einheitliche Card-Layouts für alle Formulare
- Gefährliche Aktionen (Löschen) mit `card border-danger`, dunkelroter
  Header, Warn-Alert und expliziter Doppelbestätigung – Bedeutung
  nie nur über Farbe
- Status-Pillen für War-Ergebnisse (Gewonnen/Verloren/Unentschieden):
  weiße Schrift auf gesättigten dunklen Farben, zusätzlich `aria-label`
  und Tooltip
- War-Statistik-Übersicht als Bootstrap-Stat-Cards mit Caps-Beschriftung
- Wiederverwendbare Helfer: `pc_render_war_map_cell()` für War-Map-Markup,
  `pc_admin_nav_active()` für Sidebar-Highlighting
- Header/Footer-Fallback in `header.inc.php` / `footer.inc.php` auf
  `header.pc` / `footer.pc`, falls `pc_config.header`/`footer` leer sind
- `getwarstats()` und `default_error()` auf Bootstrap-Stat-Cards bzw.
  Bootstrap-Alerts umgestellt

**Accessibility-Optimierung (WCAG-AA / AAA):**

- Bootstrap-Default-Farben in `powerclan.css` für Sehschwäche überschrieben
  (Sekundärtexte, Links, Status-Farben, Buttons, Cards)
- Standard-Links: dunkleres Blau `#0a4ea4`, immer mit Underline
- Form-Labels fett (`font-weight: 600`), Hilfetexte kontrastreicher
  und 0.9 rem groß
- 3 px gelber Fokus-Indikator statt blass-blauer Bootstrap-Default-Schatten
- Sichtbarer Skip-Link bei Tastatur-Fokus
- Brand-Badge / Topbar-Status mit eigener `pc-on-dark`-Klasse statt
  blassem `text-white-50`
- Logout-Button im Dunkelbereich: vollgelb mit schwarzer fetter Schrift
  statt blass-gelbem Outline
- Tabellen-Header: dunklerer Hintergrund + dicke Trennlinie

**Regression / Verifikation:**

- PHPStan Level 8 sauber
- 67 Unit-Tests grün
- Alle Public- und Admin-Routen liefern HTTP 200
- Headless-Chrome-Screenshots für Desktop und Mobile
- **Kein Docker-Build** – bestehende Container weiterverwendet
- Bestehende Funktionalität (CSRF, Prepared Statements, Sessions,
  Brute-Force-Drossel) **unverändert**
- Alle bestehenden Kommentare und DocBlocks erhalten

Details: [`docs/2026-05-10-Bootstrap-5-Migration-Accessibility.md`](docs/2026-05-10-Bootstrap-5-Migration-Accessibility.md)

### Version 2.2 (April 2026)

**Audit-Fixes (33 Findings):**

- Installer hart abgesichert: Lockfile-Mechanismus, Prepared Statements,
  bcrypt statt base64, CSRF-Schutz, 16-Zeichen-Passwort, Klartext-Hinweis
- Serverseitige PHP-Sessions statt Passwort-Hash im Cookie
- Login-CSRF-Token, Fehlermeldung, serverseitige E-Mail-Format-Prüfung
- Brute-Force-Drossel am Login
- HTTP-Security-Header in `admin/` und `install.php`
- `editmember.php`: CSRF-Schutz, Integer-Bindung für `icq`/`age`,
  try/catch mit sichtbarer Fehlermeldung
- CSRF-Token-Rotation nach jedem erfolgreichen Submit
- `addwar`/`editwar`: `checkdate()`-Validierung + Stunden/Minuten-Range
- News-Titel: kein `strip_tags` mehr (Output-Escaping reicht)
- `choose*.php`: Aktionslinks nur bei Berechtigung
- Mailpit-Container integriert (`powerclan_mailpit`), `msmtp` im Web-Container,
  UI-Warnung bei fehlgeschlagenem Mailversand in `addmember`/`editmember`
- Zahlreiche UX-/Grammatik-Korrekturen
- Dead-Code entfernt (`admin/editmember2.php`)
- Dokumentation: `docs/2026-04-23-Userbereichs-*.md`
  (Bugs, Improvements, Test-Coverage)

**Regressionsprüfung:** 237 PHPUnit-Tests / 460 Assertions grün,
PHPStan Level 8 sauber.

### Version 2.1 (Januar 2026)

- PHPStan Level 8, Psalm Level 4, Infection, PHPCS
- 67+ Unit-Tests, 28 Security-Tests, CI/CD-Pipeline
- CSRF-Schutz auf allen Admin-Formularen
- SQL-Injection-Fixes mit Prepared Statements
- XSS-Schutz via `e()`-Helper
- Passwort-Migration base64 → bcrypt

### Version 2.0 (2025)

- PHP 8.4-Kompatibilität
- `declare(strict_types=1)` in allen Dateien
- Docker-Entwicklungsumgebung
- Umstellung auf MIT-Lizenz

---

## Dokumentation

Weiterführende Dokumente im Repository:

| Datei                                            | Inhalt                                     |
| ------------------------------------------------ | ------------------------------------------ |
| `README.md`                                      | Dieses Dokument                            |
| `readme.html`                                    | HTML-Version der Dokumentation             |
| `SECURITY.md`                                    | Security-Policy + Meldewege                |
| `CONTRIBUTING.md`                                | Mitwirken am Projekt                       |
| `docs/2026-05-10-Bootstrap-5-Migration-Accessibility.md` | Bootstrap-5-Migration + WCAG-Kontraste |
| `docs/2026-04-23-Userbereichs-bugs.md`           | Audit-Report: 33 Bugs (alle behoben)       |
| `docs/2026-04-23-Userbereichs-improvements.md`   | Audit-Report: 32 UX/Workflow-Vorschläge    |
| `docs/2026-04-23-Userbereichs-test-coverage.md`  | Audit-Report: vollständige Testmatrix      |
| `docs/superpowers/plans/2026-04-23-userbereichs-bugs-fixen.md` | Fix-Plan zu den Audit-Findings |

Online:

- Projekt-Portal: <https://www.powerscripts.org>
- Projektseite mit Video-Anleitungen: <https://www.powerscripts.org/projects-4.html>
- Quellcode: <https://github.com/schubertnico/PowerClan>

---

## Kontakt & Impressum

**Entwicklung & Vertrieb:**

```text
SchubertMedia
Inhaber: Nico Schubert
Stauffenbergallee 57
99085 Erfurt
Deutschland
```

- Telefon: +49 (0) 3612 3002247 (Mo.–Fr. 9–12 Uhr und 13–18 Uhr)
- Telefax: +49 (0) 3612 3004636
- E-Mail: <info@schubertmedia.de>
- Web: <https://www.powerscripts.org>

**Support:**

- Allgemeine Anfragen: <info@schubertmedia.de>
- Sicherheitshinweise: <security@powerscripts.org>
- Bugs & Features: <https://github.com/schubertnico/PowerClan/issues>

---

## Lizenz

MIT License – siehe [`LICENSE`](LICENSE).

Copyright © 2001–2026 PowerScripts / SchubertMedia

---

*PowerClan – <https://www.powerscripts.org/projects-4.html>*

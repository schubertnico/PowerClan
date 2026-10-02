# Security Policy

## Unterstützte Versionen

| Version | Unterstützt | Hinweis |
|---------|-------------|---------|
| 2.4.x | :white_check_mark: | Aktuell, PHP 8.4 |
| 2.0.x – 2.3.x | :x: | Bitte mit `update.php` auf 2.4 aktualisieren |
| 1.x | :x: | Nicht mehr unterstützt |

Sicherheitskorrekturen erscheinen nur für 2.4. Wie eine Installation ab 2.0
auf 2.4 gebracht wird, steht in der [README](README.md#update-von-2x-auf-24).

---

## Sicherheitslücke melden

Wenn Du eine Sicherheitslücke in PowerClan gefunden hast, melde sie bitte **nicht** öffentlich in den GitHub Issues.

### Kontakt

| Methode | Adresse |
|---------|---------|
| E-Mail | security@powerscripts.org |
| PGP Key | Auf Anfrage verfügbar |

### Was wir erwarten

- Beschreibung der Schwachstelle
- Schritte zur Reproduktion
- Betroffene Versionen
- Mögliche Auswirkungen
- Proof of Concept (falls möglich)

### Was Du erwarten kannst

- Bestätigung innerhalb von 48 Stunden
- Regelmäßige Updates zum Status
- Fix innerhalb von 14 Tagen (kritisch) / 30 Tagen (normal)
- Anerkennung nach Behebung (falls gewünscht)
- CVE-Zuweisung bei Bedarf

---

## Neu in 2.4 (Kurzüberblick)

| Schutz | Umsetzung |
|--------|-----------|
| Anmeldedrossel | Höchstens 10 Fehlversuche je IP-Adresse **oder** je E-Mail-Adresse in 15 Minuten, danach HTTP 429 mit Wartezeit; Tabelle `pc_login_attempts`, Einträge älter als ein Tag werden gelöscht |
| Leerlauf-Abmeldung | Nach 120 Minuten ohne Seitenaufruf |
| Passwortwechsel | Meldet alle anderen Sitzungen ab (`pc_members.pw_changed`); E-Mail- und Passwortänderung im Profil nur mit aktuellem Passwort |
| Rechte | Nur Superadmins vergeben Rechte; „Mitglieder bearbeiten“ erreicht keine Superadmins und keine Konten mit Rechten, die der Bearbeiter nicht hat; eigene Daten nur im Profil |
| BB-Codes | Tags nur paarweise; `[url]` nur mit `http(s)://`, `[email]` nur mit gültiger Adresse; behebt eine XSS-Lücke |
| Uploads | Screenshots nur JPG, PNG, WebP, am Inhalt geprüft; `showpic.php` nur für lokale Bilder unter `images/` |
| URLs | Homepage-Felder und Adresse der Clanseite nur mit `http(s)://` |
| Installer | Eigenes Passwort statt Zufallspasswort per Mail, Knopf zum Löschen von `install.php` |
| Update | `update.php` startet erst nach Anmeldung als Superadmin, ergänzt nur und löscht nichts, bietet danach einen Knopf zum Löschen |
| Datenschutz | E-Mail-Adresse im öffentlichen Profil nur auf Wunsch des Mitglieds (Vorgabe aus) |

---

## Implementierte Sicherheitsmaßnahmen

### 1. SQL Injection Prevention

**Status:** :white_check_mark: 100% Prepared Statements

Alle Datenbankabfragen verwenden Prepared Statements:

```php
// Korrekte Implementierung
$stmt = $conn->prepare('SELECT * FROM pc_members WHERE id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
```

**Tests:** `tests/Security/SQLInjectionTest.php` (6 Tests)

### 2. Cross-Site Scripting (XSS) Schutz

**Status:** :white_check_mark: Alle Ausgaben maskiert

Alle Benutzereingaben werden vor der Ausgabe maskiert:

```php
// e() Helper Funktion (ungültiges UTF-8 wird ersetzt)
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Verwendung
echo e($userInput);
```

BB-Codes in News (seit 2.4): Der Text wird zuerst maskiert, danach werden nur
paarweise Tags (`[b]`, `[i]`, `[u]`) umgesetzt. Links aus `[url]` entstehen nur
mit `http(s)://`-Ziel und `rel="noopener noreferrer"`, Links aus `[email]` nur
mit gültiger Adresse ohne Zusätze. Alles andere bleibt als Text stehen.

**Tests:** `tests/Security/XSSProtectionTest.php` (14 Tests),
`tests/Security/BBCodeXSSTest.php` (29 Tests)

### 3. Cross-Site Request Forgery (CSRF) Schutz

**Status:** :white_check_mark: Alle Formulare geschützt

Token-basierter CSRF-Schutz auf allen POST-Formularen. Seit 2.4 gilt ein
Token für die ganze Sitzung und wird beim Anmelden erneuert, damit mehrere
Tabs nebeneinander funktionieren. Das Abmelden verlangt ebenfalls das Token.

```php
// In Formularen
<form method="post">
    <?= csrf_field() ?>
    <!-- Formularfelder -->
</form>

// Serverseitige Prüfung am Anfang jeder POST-Verarbeitung
csrf_check(); // ungültig: Fehlerseite mit HTTP 403
              // (HTTP 413, wenn die Daten größer als post_max_size waren)
```

Anmeldeformular, Installer und `update.php` haben eigene Tokens.

**Tests:** `tests/Security/CSRFProtectionTest.php` (12 Tests)

### 4. Sichere Passwort-Speicherung

**Status:** :white_check_mark: `password_hash()` mit automatischer Migration

```php
// Passwort hashen
$hash = password_hash($password, PASSWORD_DEFAULT);

// Passwort verifizieren
$valid = password_verify($password, $hash);

// Alte base64-Passwörter werden bei der Anmeldung umgestellt
if (hash_equals($storedPassword, base64_encode($password))) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    // In Datenbank aktualisieren...
}
```

Regeln seit 2.4 (`pc_password_problem()`): mindestens 8, höchstens 100
Zeichen, kein Leerzeichen am Anfang oder Ende. Passwörter werden nie gekürzt
oder getrimmt.

### 5. Session-Sicherheit

**Status:** :white_check_mark: Vollständig konfiguriert

```php
// admin/session.inc.php
session_name('pc_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
```

- Serverseitige Sitzung, kein Passwort-Hash im Cookie
- Neue Sitzungs-ID bei der Anmeldung
- Leerlauf-Abmeldung nach 120 Minuten (`PC_SESSION_IDLE_TIMEOUT`)
- Eine Sitzung, die vor dem letzten Passwortwechsel begonnen hat
  (`pw_changed` > Anmeldezeitpunkt), wird verworfen

### 6. Anmeldedrossel

**Status:** :white_check_mark: Serverseitig je IP-Adresse und E-Mail-Adresse

- Höchstens 10 Fehlversuche je IP-Adresse oder je E-Mail-Adresse in 15 Minuten
  (`PC_LOGIN_MAX_FAILURES`, `PC_LOGIN_WINDOW`)
- Danach HTTP 429 und eine Meldung mit Wartezeit im Anmeldeformular
- Eine erfolgreiche Anmeldung löscht die Fehlversuche der E-Mail-Adresse;
  Einträge, die älter als einen Tag sind, werden beim nächsten Anmeldeversuch
  gelöscht
- Gleiche Rechenzeit bei unbekannten Adressen, damit sich Konten nicht erraten
  lassen
- Fehlt die Tabelle `pc_login_attempts` (Update noch nicht ausgeführt), zählt
  PowerClan ersatzweise je Sitzung

Wer den Adminbereich zusätzlich abschirmen will, findet in `admin/.htaccess`
einen vorbereiteten Block für HTTP-Basic-Auth.

### 7. Rechteprüfung

**Status:** :white_check_mark: Serverseitig bei jeder Aktion

- Rechte sehen und vergeben nur Superadmins. Manipulierte Formulare können
  keine Rechte freischalten.
- Mit `member_edit` lassen sich nur Mitglieder bearbeiten, die kein
  Superadmin sind und keine Rechte haben, die der Bearbeiter nicht hat. Sonst
  ließe sich über E-Mail-Adresse und Passwort ein mächtigeres Konto übernehmen.
- Die eigenen Daten ändert jeder nur im Profil, mit aktuellem Passwort.
- Das Menü zeigt nur erlaubte Funktionen; die Konfiguration nur Superadmins.

**Tests:** `tests/Integration/MemberRightsTest.php` (16 Tests)

### 8. Input Validierung

**Status:** :white_check_mark: Typ-strenge Validierung

```php
// E-Mail Validierung
function validate_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// URLs nur mit http:// oder https:// (seit 2.4)
pc_valid_url($homepage);

// Ergebnisse als „eigene:gegnerische Runden“, etwa 13:11 (seit 2.4)
pc_parse_result($res1);
```

Header- und Footer-Datei in der Konfiguration: nur ein Dateiname im
PowerClan-Ordner mit der Endung `.pc`, `.html` oder `.htm`, keine PHP-Seiten.

### 9. File Upload Sicherheit

**Status:** :white_check_mark: Mehrschichtige Validierung

- Screenshots der Clanwars nur als JPG, PNG oder WebP
- Typ am Dateiinhalt geprüft (`getimagesize()` und `finfo`); die Endung der
  gespeicherten Datei ergibt sich aus dem erkannten Typ, nicht aus dem
  hochgeladenen Dateinamen
- Größe gegen `upload_max_filesize` und `post_max_size`, verständliche
  Fehlermeldungen
- Feste Dateinamen `images/wars/{id}_map{n}.{ext}`, kein Pfad aus der Eingabe
- Beim Löschen eines Clanwars werden die Screenshots mit entfernt

```php
// Erlaubte Typen (admin/wars.inc.php)
const PC_WAR_IMAGE_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
```

`showpic.php` zeigt nur vorhandene Bilder unter `images/` (jpg, jpeg, png,
gif, webp); externe Adressen und Pfade mit `..` werden abgewiesen.

### 10. Installer und Update

- `install.lock` sperrt den Installer; liegt schon eine `config.inc.php` vor,
  startet er ebenfalls nicht.
- Der Superadmin wählt sein Passwort im Installer selbst; es wird nicht per
  Mail verschickt.
- Installer und `update.php` bieten nach dem Lauf einen Knopf, der die Datei
  löscht. Fehlen die Schreibrechte, muss die Datei per FTP gelöscht werden.
- `update.php` führt Änderungen erst nach Anmeldung als Superadmin aus,
  ergänzt nur fehlende Tabellen und Spalten und löscht keine Daten.

---

## Statische Analyse

PowerClan verwendet mehrere statische Analyse-Tools:

| Tool | Level | Status |
|------|-------|--------|
| PHPStan | Level 8 | :white_check_mark: 0 Fehler |
| Psalm | Level 4 | :white_check_mark: 0 Fehler |
| PHP-CS-Fixer | PSR-12 | :white_check_mark: Konform |

```bash
# Alle Checks ausführen
composer run check

# Einzelne Tools
composer run phpstan    # PHPStan Level 8
composer run psalm      # Psalm Level 4
```

---

## Security Tests

61 automatisierte Security Tests in vier Testklassen (insgesamt 500 PHPUnit-Tests):

| Testsuite | Tests | Prüft |
|-----------|-------|--------|
| BBCodeXSSTest | 29 | BB-Codes: Link-Ziele, Tag-Paare, Payload-Neutralisierung |
| CSRFProtectionTest | 12 | Token-Generierung, Validierung |
| SQLInjectionTest | 6 | Prepared Statements, Escaping |
| XSSProtectionTest | 14 | HTML-Escaping, Payload-Neutralisierung |

Weitere sicherheitsrelevante Tests stehen in `tests/Integration/`
(`AuthenticationTest`, `MemberRightsTest`, `UpdateTest`).

```bash
# Security Tests ausführen
composer run test:security
```

---

## Sicherheits-Checkliste für Entwickler

### Vor jedem Commit

- [ ] `composer run check` besteht
- [ ] Keine neuen PHPStan/Psalm Fehler
- [ ] Security Tests bestehen
- [ ] Alle SQL-Queries verwenden Prepared Statements
- [ ] Alle Ausgaben sind maskiert mit `e()`
- [ ] Alle POST-Formulare haben CSRF-Token
- [ ] Neue Aktionen prüfen die Rechte serverseitig (`pc_can()`)

### Vor jedem Release

- [ ] `composer audit` zeigt keine Schwachstellen
- [ ] Alle 500 Tests bestehen
- [ ] PHPStan Level 8 ohne Fehler
- [ ] Psalm Level 4 ohne Fehler
- [ ] Security Tests (61) bestehen
- [ ] Dokumentation aktualisiert

---

## Bekannte Einschränkungen

| Einschränkung | Empfehlung |
|----------------|------------|
| install.php | Nach der Installation löschen (Knopf im letzten Schritt oder per FTP) |
| update.php | Nach dem Update löschen (Knopf oder per FTP) |
| Standard-Admin aus powerclan.sql | `admin@example.com` / `admin123` nur bei manueller Installation; sofort ändern |
| Admin-Bereich | Optional zusätzlich mit HTTP-Basic-Auth schützen (Block in `admin/.htaccess`) |
| HTTP | HTTPS dringend empfohlen (sonst kein `Secure`-Cookie) |
| Alte Tabellen-Zeichensätze | `update.php` stellt sie nicht auf utf8mb4 um |
| Alte Browser | Moderne Browser mit SameSite-Support |

---

## Security Changelog

### Version 2.4 (Oktober 2026)

- :white_check_mark: BB-Codes neu: Links nur mit `http(s)://`, Tags nur paarweise,
  XSS-Lücke über `[url]`/`[email]` behoben
- :white_check_mark: Rechte: Nur Superadmins vergeben Rechte; „Mitglieder bearbeiten“
  erreicht keine Superadmins und keine mächtigeren Konten mehr
- :white_check_mark: Anmeldedrossel serverseitig je IP und E-Mail-Adresse
  (Tabelle `pc_login_attempts`) statt je Sitzung
- :white_check_mark: Leerlauf-Abmeldung nach 120 Minuten, Passwortwechsel meldet
  andere Sitzungen ab, aktuelles Passwort für E-Mail- und Passwortänderung
- :white_check_mark: CSRF-Token je Sitzung, Abmelden mit Token
- :white_check_mark: Screenshots: Typprüfung (JPG/PNG/WebP), Homepage-Felder nur mit
  `http(s)://`, `showpic.php` nur für lokale Bilder
- :white_check_mark: Installer mit eigenem Passwort, `update.php` nur nach Anmeldung
  als Superadmin, Knöpfe zum Löschen beider Dateien
- :white_check_mark: E-Mail-Adresse öffentlich nur auf Wunsch des Mitglieds
- :white_check_mark: 61 Security Tests, 500 PHPUnit-Tests insgesamt

### Version 2.3 (Mai 2026)

- :white_check_mark: Bootstrap-5-Migration ohne Security-Regression
- :white_check_mark: CSRF-Schutz, Prepared Statements, Brute-Force-Drossel,
  serverseitige Sessions, Path-Traversal-Schutz unverändert weitergeführt
- :white_check_mark: Bootstrap lokal in `assets/bootstrap-5.3.3/` ausgeliefert
  (kein externes CDN, keine SRI-Hash-Pflege nötig)
- :white_check_mark: Accessibility-Optimierung (kontrastreichere Defaults,
  Skip-Link, sichtbarer Fokus-Indikator) reduziert Risiko von
  Fehlbedienung gefährlicher Aktionen

### Version 2.1 (Januar 2026)

- :white_check_mark: PHPStan auf Level 8 erhöht
- :white_check_mark: Psalm Level 4 hinzugefügt
- :white_check_mark: 28 Security Tests implementiert
- :white_check_mark: Infection Mutation Testing
- :white_check_mark: GitHub Actions Security Audit

### Version 2.0 (2025)

- :white_check_mark: CSRF-Schutz für alle Admin-Formulare
- :white_check_mark: SQL Injection in editmember2.php behoben
- :white_check_mark: Passwort-Hashing von base64 auf bcrypt
- :white_check_mark: Session-Cookies mit HttpOnly und SameSite
- :white_check_mark: Path Traversal in showpic.php behoben

---

## Ressourcen

- [OWASP Top 10](https://owasp.org/www-project-top-ten/)
- [PHP Security Best Practices](https://www.php.net/manual/en/security.php)
- [CWE/SANS Top 25](https://cwe.mitre.org/top25/)

---

*PowerClan Security Team - security@powerscripts.org*

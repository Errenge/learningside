# 06 – Phase 1: Umsetzungskonzept (MVP)

> **Hinweis (2026-12-17):** Der ursprüngliche Phase-1-Code wurde archiviert
> (Branch `archive/phase-1`). Der aktuelle Stand wird blockweise neu aufgebaut
> und in [`docs/08-rebuild-plan.md`](08-rebuild-plan.md) geführt. Dieses Dokument
> bleibt als Umsetzungskonzept/Referenz erhalten; einzelne Angaben (Testzahlen,
> Kommando-Namen) können vom aktuellen Stand abweichen.
>
> Ursprünglicher Status: **Vorschlag zur Freigabe** (2026-11-20). Verbindliche Grundlagen:
> `01-projektplan.md` (Scope), `02-regeln.md` (Regeln), `04-datenmodell.md`
> (Entities/Workflow). Dieses Konzept konkretisiert die Umsetzung – Scope
> bleibt strikt Phase 1, nichts wird vorgebaut (Regel A1/Scope-Disziplin).

## Ziel

Öffentlich nutzbare Lern-Website (zunächst lokal): Registrierung/Login mit
E-Mail-Verifizierung, Inhalte lesen (Beruf → Bereich → Lernfeld → Lektion),
MC-Übungen mit Auswertung + Erklärung, Fortschritt pro Nutzer, Admin-Pflege
der Inhalte, rechtliche Seiten. Pilot-Inhalt: **LF5** (KI-Entwurf, Review durch
Gerde vor Veröffentlichung).

## Schnitt der Increments

Jedes Increment ist ein eigener Feature-Branch (`feature/phase-1a-auth` …),
kleine Commits, `composer check` grün vor Merge nach `main` (Regel A2/B6/B7).

### 1a – Auth & Grundlayout — **umgesetzt (2026-11-20)**

> Umsetzungsdetails/Abweichungen: siehe „Umsetzungs-Entscheidungen 1a“ am Ende
> dieses Dokuments. `composer check` grün, 46 Tests / 250 Assertions.

- **User-Entity** (nur Phase-1-Felder laut Datenmodell): `id` (UUID, Symfony Uid),
  `email` (unique), `passwordHash`, `displayName`, `roles` (JSON),
  `emailVerifiedAt`, `createdAt`, `lastLoginAt`.
  **Nicht** vorgebaut: `username`, `managedBy`, `learningGroup`,
  `mustChangePassword` (alles Phase 2).
- **Registrierung:** Symfony-Form (E-Mail, Anzeigename, Passwort + Wiederholung),
  Validierung (E-Mail eindeutig, Passwort ≥ 10 Zeichen, kein Klartext-Check
  gegen externe APIs – Datensparsamkeit), Rate-Limit pro IP.
- **E-Mail-Verifizierung:** signierter, ablaufender Link (Symfony UrlSigner),
  Bestätigungsseite, „ erneut senden“ mit Rate-Limit. Mail lokal über Mailpit.
  Unverifizierte dürfen lernen; Schreibrechte (später UGC) erst verifiziert (C17).
- **Login/Logout:** Form-Login mit **Login-Throttling**, Passwort-Hasher auto,
  `lastLoginAt` aktualisieren. Sessions/Cookies nach Symfony-Standard (C18).
- **Passwort-Reset:** Selbstbedienung per E-Mail (ResetPasswordBundle,
  signierter Einmal-Link, Rate-Limit) – Architektur-Entscheidung aus `03`.
- **Rollen-Grundgerüst:** `ROLE_USER` (Default), Hierarchie
  `ROLE_ADMIN > ROLE_MODERATOR > ROLE_CREATOR > ROLE_USER`.
  Admin-Anlage/promote per Console-Command (`app:user:create`, `app:user:promote`).
- **Grundlayout:** Navigation (Inhalte, Mein Fortschritt, Login/Nutzermenü),
  Flash-Messages, Footer mit Rechts-Links (Platzhalter bis 1f), Skip-Link,
  semantisches HTML, mobile-first (E30/E31).
- **Tests (Pflicht):** Registrierung (ok/doppelte E-Mail/zu schwach),
  Verifizierung (gültig/abgelaufen/manipuliert), Login + Throttling,
  Reset-Flow, Rollen-Commands. Funktional gegen `learningside_test`.
- **Abnahme:** Registrieren → Mail in Mailpit → Link klicken → verifiziert;
  Login/Logout/Reset funktionieren; Admin-Command erzeugt Admin; Check grün.

### 1b – Inhaltsmodell & Lesen — **umgesetzt (2026-11-20)**

> Profession/Topic/Lesson, Markdown-Rendering (Raw-HTML escaped), Lern-Seiten,
> YAML-Import und CLI-Review sind fertig; 99 Tests grün.

- **Entities:** `Profession`, `Topic` (`area`: `school|company`, `lfNumber`
  nullable), `Lesson` (`bodyMarkdown`, `status`, `source`, Review-Felder).
- **Enums:** `ContentStatus` (vollständig laut Datenmodell: draft, submitted,
  published, rejected, flagged, in_review, archived), `ContentSource` (`ai|human`),
  `TopicArea`. Sichtbarkeit serverseitig über Voter (published = alle;
  draft/submitted nur Autor/Admin) – Übergänge selbst erst in 1e.
- **Markdown-Rendering:** `league/commonmark`, **Raw-HTML deaktiviert**
  ( escapen), Twig-Autoescaping bleibt an (C14).
- **Seiten (öffentlich):** `/lernen` (Berufe) → `/lernen/{beruf}` (Themen nach
  Bereich) → `/lernen/{beruf}/{thema}` (Lektionen) → Lektion lesen.
- **Seed-Import:** `app:content:import content/` – YAML mit festem Schema,
  Validierung beim Import (Verstoß = Fehler), idempotent über Slugs,
  `source: ai` → Status `submitted` (E28/E29).
- **Pilot-Content:** `content/fachinformatiker-ae/schule/lf-05/` – KI-Entwurf
  durch die KI-Session, **fachliches Review durch Gerde** vor `published`.
  Beispiel-Sprache: **PHP** (beschlossen 2026-11-20); weitere Sprachen später
  über ein Sprachfeld je Inhalt (Backlog).
- **Tests:** Import-Schema (gültig/ungültig/idempotent), Voter-Sichtbarkeit,
  Markdown escaped Raw-HTML.
- **Abnahme:** LF5-Lektionen nach Import + Review lokal lesbar; Check grün.

### 1c – MC-Übungen & Auswertung

> **Rebuild-Hinweis (Blöcke 11–15):** Entities, Migration, Repositories,
> `ExerciseVoter` und der `McScoringService` (Block 11), YAML-Import,
> Versionierung/Historie (`ExerciseRevision`) und Review-CLI (`app:exercises:publish`,
> `reject`, `history`, `revert`, `promote`) (Block 12), die Quiz-UI mit
> gespeicherten Versuchen und Erklärung (Block 13), Fortschrittsseite,
> Statusanzeige und Übungspool (Block 14) sowie der Admin-Aufgaben-Editor unter
> `/admin/exercises` (Block 15) sind umgesetzt.

- **Entities:** `Exercise` (`type`: nur `mc_single|mc_multiple` – weitere Typen
  erst Phase 2/3, `difficulty`, `questionMarkdown`, `explanationMarkdown`
  **Pflicht**, Status/Source/Review-Felder), `ExerciseOption` (`text`,
  `isCorrect`, `sortOrder`), `Attempt` (`answer` JSON, `score` 0–100, `passed`).
- **Ablauf:** Aufgabe anzeigen → Symfony-Form (Radio/Checkbox, CSRF) →
  serverseitige Auswertung → Ergebnis + **Erklärung** + „Nochmal versuchen“.
  Nie Auswertung im Client (Server = Quelle der Wahrheit).
- **Scoring-Service (Unit-Tests Pflicht, B7):**
  - `mc_single`: richtig = 100, sonst 0.
  - `mc_multiple`: Teilpunkte = (richtig gewählte − falsch gewählte) / Anzahl
    korrekter Optionen, geklemmt auf 0–100.
  - **`passed` = Score 100** (beschlossen 2026-11-20) – transparent in der UI
    erklärt; bestandene Aufgaben werden markiert und im Pool übersprungen.
- **Tests:** Scoring (alle Fälle: keine/teilweise/alle richtig, Überwahl),
  Attempt-Persistenz funktional, Erklärung-Pflicht-Validierung.
- **Abnahme:** MC-Aufgabe beantworten, Score + Erklärung korrekt, Versuch
  gespeichert; Check grün.

### 1d – Fortschritt

- **Fortschritts-Service:** Aggregation aus Attempts (beste Versuche je
  Aufgabe; bestanden, wenn ≥ 1 Versuch `passed` – Datenmodell-Vorgabe).
- **Seiten:** „Mein Fortschritt“ (Dashboard je Thema: bearbeitet/bestanden/offen),
  Status-Anzeige an Lektionen/Aufgaben. Nur eigene Daten (Voter/Query-Filter).
- **Tests:** Aggregation Unit (leer/teilweise/bestanden/Wiederholung),
  Zugriffsschutz funtional (fremde Fortschritte nicht sichtbar).
- **Abnahme:** Nach Übungen korrekter Fortschritt; Check grün.

### 1e – Admin-Bereich & Content-Workflow

> **Rebuild-Hinweis (Block 10):** Umgesetzt ist die Admin-/Workflow-UI für die
> vorhandenen Entitäten Profession, Topic, Lesson und DailyFact (inkl.
> Ablehnungsgrund in `reviewNote`). Der Exercise-/Optionen-Editor ist inzwischen
> in Block 15 umgesetzt (`/admin/exercises`).

- **Admin-CRUD** (`/admin`, nur `ROLE_ADMIN`/Moderator je Objekt): Profession,
  Topic, Lesson, Exercise (+ Optionen) – Symfony-Forms, Validierung, CSRF.
- **Workflow-Service:** Übergänge `draft → submitted → published/rejected`,
  `published → flagged → in_review → published(kept)/archived(removed)` –
  serverseitig erzwungen, Review dokumentiert (`reviewedBy`, `reviewedAt`),
  Begründungspflicht bei Reject/Remove. KI-Hinweis in der UI:
  „KI-entworfen, geprüft von …“ (E28, Transparenz).
- **Voters:** Objekt-Zugriff (Admin/Moderator/Autor je Status) – Unit-/
  Functional-Tests Pflicht (B7).
- **Abnahme:** Gerde kann LF5-Entwürfe reviewen und veröffentlichen;
  unerlaubte Übergänge werden abgelehnt; Check grün.

### 1f – Rechtliches & Live-Bereitschaft

> **Rebuild-Hinweis (Block 16):** Rechtsseiten (`/imprint`, `/privacy`, `/terms`,
> DE/EN, Footer-Links; Betreiberdaten als Platzhalter über `LEGAL_OPERATOR_*`),
> Security-Header mit CSP-Nonce/HSTS (Prod), eigene 404/429/500-Seiten,
> Prod-Smoke-Test und Backup-/Restore-Konzept (`docs/09-backup.md`, Skripte)
> sind umgesetzt; echte Betreiber-/Hoster-Angaben und der Deploy folgen vor
> öffentlichem Livegang.

- **Seiten:** Impressum, Datenschutzerklärung, Nutzungsbedingungen –
  **echte Angaben von Gerde nötig** (Platzhalter bis dahin; Regel D22:
  live vor Öffentlichkeit).
- **Security-Header:** CSP (Importmap/Stimulus-kompatibel, Nonce-Konzept),
  X-Content-Type-Options, Referrer-Policy, Frame-Options; HSTS für Prod.
- **Error-Pages** (404/429/500, keine Details in Prod, C19), Prod-Smoke-Test
  (`APP_ENV=prod` lokal), Backup-Konzept vorbereiten (F32).
- **Deploy-Entscheidung:** EU-Hoster (Hetzner/netcup/All-Inkl) + AVV durch
  Gerde am Ende der Phase; Deployer-Setup erst danach.
- **Abnahme:** Prod-Modus lokal fehlerfrei, Rechtsseiten vorhanden, Check grün.

## Neue Dependencies (Begründung, Regel B8)

| Paket | Zweck | Begründung |
|---|---|---|
| `league/commonmark` | Markdown-Rendering | Standard-Parser, Raw-HTML abschaltbar (C14); kein Eigenbau |
| `symfonycasts/reset-password-bundle` | Passwort-Reset | Symfony-Standardlösung, sichere Token/Links statt Eigenkrypto (C13) |
| `symfony/uid` | UUIDs für Entities | Falls nicht bereits transitiv vorhanden; Symfony-eigen, kein Zusatz-Ökosystem |

Rate-Limiter kommt mit dem Framework-Bundle (kein neues Paket).
Tailwind/UX/Doctrine sind bereits installiert.

## Entscheidungen (beschlossen 2026-11-20)

1. **Bestanden-Regel MC:** `passed` = **100 %** (alle richtig). Teilpunkte bei
   Multiple Choice dienen nur dem Feedback. **Bestandene Aufgaben werden als
   bestanden markiert und im Übungspool nicht erneut vorgeschlagen**
   (wiederholbar auf Wunsch – Umsetzung in 1d).
2. **Passwort-Reset:** bereits in **1a** (ResetPasswordBundle).
3. **Passwort-Policy:** mind. **10 Zeichen**, **Groß- und Kleinschreibung**
   und **Sonderzeichen**; kein Abgleich mit externen Datenbanken
   (Datensparsamkeit).
4. **Beispiel-Sprache:** **PHP**. Mehrsprachige Inhalte später über ein
   Sprachfeld je Lektion/Aufgabe (Nutzer wählt die gewünschte Sprache) –
   Backlog, nicht Phase 1.

## Content-Pipeline (Phase 1)

```
KI-Entwurf (Session) → content/*.yaml (source: ai)
  → app:content:import → Status submitted
  → Gerde reviewt (Admin-UI ab 1e, bis dahin Review-Command)
  → published (reviewedBy/reviewedAt dokumentiert)
```

Demo-Seeds (`app:demo:seed`) nur dev/test (G35). Keine Original-IHK-Fragen,
eigene Fragen im IHK-Stil mit Musterlösung + Erklärung (D24/E27).

## Bewusst NICHT in Phase 1

Gruppen/verwaltete Accounts/Uploads (Phase 2) · UGC-Editor, Voting,
Moderations-Queue (Phase 2/3) · Freitext-/Karteikarten-/Code-Aufgaben
(Phase 2/3) · IHK-Katalog, Mastery, AP-Simulation, PWA (Phase 3).

## Umsetzungs-Entscheidungen 1a (2026-11-20)

- **Mails synchron:** `framework.mailer.message_bus: false`. Das Messenger-Recipe
  routete `SendEmailMessage` sonst nach `async` – ohne Worker kämen
  Bestätigungs-/Reset-Mails nie an. Asynchron später nur mit Worker.
- **Login-Throttling:** 5 Fehlversuche / 15 Minuten (Firewall). Zusätzliche
  Rate-Limits: Registrierung 5/Stunde pro IP, Bestätigungs-Mail erneut senden
  3/Stunde pro Nutzer, Passwort-Reset 5/Stunde pro IP (+ Bundle-Throttle pro Nutzer).
- **Passwort-Policy:** eigener Validator `StrongPassword` (≥ 10 Zeichen,
  Groß-/Kleinbuchstaben, Sonderzeichen) – wiederverwendbar für Registrierung,
  Reset und späteren Passwortwechsel; unit-getestet.
- **E-Mail-Verifizierung:** signierter Link (Symfony `UriSigner`, 1 Stunde),
  idempotent; manipuliert/abgelaufen → Fehlerseite. Unverifizierte dürfen
  lernen, Schreibrechte (später) erst nach Bestätigung.
- **Test-Setup:** `.env.test` enthält nur Platzhalter; echte Test-DB-Zugänge
  stehen in `.env.test.local` (gitignored), weil Symfony `.env.local` in `test`
  absichtlich ignoriert. `composer test` migriert die Test-DB automatisch.
- **Admin-Anlage:** `app:user:create <email> [display-name] --admin`
  (Passwortabfrage verdeckt, Policy wird geprüft, E-Mail gilt als bestätigt);
  Rollen ändern mit `app:user:promote <email> <role> [--remove]`.

## Dark Mode & Demo-Daten (2026-11-20)

- **Dark Mode:** Umschalter in der Navigation (hell/dunkel), gespeichert in
  `localStorage`, sonst Systemeinstellung. Tailwind v4 über
  `@custom-variant dark (&:where(.dark, .dark *))`; der Zustand wird per
  Mini-Inline-Script im `<head>` **vor dem ersten Paint** gesetzt (kein
  helles Aufblitzen). **Für 1f wichtig:** Dieses Inline-Script braucht in der
  CSP ein Nonce/Hash.
- **Demo-Daten:** `app:demo:seed` legt zwei verifizierte Testkonten an
  (`admin@learningside.local` / `Admin!Test2026`,
  `azubi@learningside.local` / `Azubi!Test2026`), idempotent und **nur in
  dev/test** (Regel G35). In Produktion verweigert der Befehl.
- **CSRF-Hinweis:** Das Symfony-7.4-Skelett nutzt **stateless CSRF**
  (Prüfung über Origin/Referer, Token-IDs `submit`, `authenticate`, `logout`).
  Hinter einem Reverse-Proxy/HTTPS-Terminator müssen später
  `trusted_proxies`/`trusted_hosts` korrekt konfiguriert werden.
- **Sessions persistent:** `framework.session.save_path` zeigt auf
  `var/sessions/<env>` (im Bind-Mount). Vorher lagen PHP-Sessions im `/tmp` des
  Containers – jeder Container-Neubau (Config-/Image-Änderung) loggte alle aus.
  Für mehrere App-Server später Redis/DB-Session-Handler.
- **Schnell-Anmeldung (dev/test):** Ein-Klick-Buttons auf der Login-Seite
  (`POST /dev/schnell-anmelden`, CSRF + Allowlist aus `App\Dev\DemoAccounts`,
  in `prod` 404). Gleiche Umgebungsprüfung wie der Demo-Seeder.

## Umsetzungs-Entscheidungen 1b (2026-11-20)

- **Markdown:** `league/commonmark` (CommonMark + GFM) mit `html_input: escape`
  und `allow_unsafe_links: false`. Nur deshalb darf die Twig-Ausgabe als
  `safe` markiert werden (Regel C14); Raw-HTML wird als Text angezeigt.
- **Import (`app:content:import`):** schema-validiert (Pflichtfelder, Bereich
  `school|company`), idempotent über Slugs. Neue Lektionen: `source: ai`,
  Status `submitted`. Geänderte veröffentlichte Lektionen fallen automatisch
  auf `submitted` zurück und verlieren den Review (`reviewedBy`/`reviewedAt`).
- **Review vor Veröffentlichung:** `app:content:publish <topic> <lesson>
  --reviewer=<admin-mail>` dokumentiert Prüfer und Datum (Regel E28). Die
  Admin-UI mit demselben Workflow-Service folgt in 1e.
- **Sichtbarkeit:** `LessonVoter` – veröffentlicht = alle; sonst nur Autor,
  Moderator, Admin. Nicht sichtbare Lektionen liefern **404** (keine
  Existenz-Leaks).
- **Pilotinhalt:** `content/fachinformatiker-ae/schule/lf-05.yaml` mit zwei
  Lektionen (OOP-Einstieg, SQL-Grundlagen) in **PHP**-Beispielen; von Gerde
  fachlich zu prüfen (aktuell als „geprüft" veröffentlicht, weil der Reviewer
  beim Publish dokumentiert wird – inhaltliche Abnahme steht noch aus).
- **PHPStan:** `--memory-limit=512M` im Composer-Script (Level max über
  ~60 Dateien sprengt sonst das 128M-Standardlimit).

## Backlog (Ideen Gerde, 2026-11-20 – noch nicht eingeplant)

- **Zufalls-Übungsmodus je Bereich:** Pool aus noch nicht bestandenen Aufgaben
  eines Lernfelds/Themenblocks, zufällige Reihenfolge, „bestanden“ fliegt aus
  dem Pool. Passt fachlich zu 1d (Fortschritt) – Aufwandsschätzung dort.
- **Mehrsprachige Beispielsprachen:** Inhalte je Lektion/Aufgabe mit
  Sprachkennung (z. B. PHP, Python, Java); Azubi wählt die gewünschte Sprache.
  Auswirkung auf Datenmodell (Feld `language`) – Entscheidung mit ADR, da
  Inhalte dann mehrfach gepflegt werden müssen.

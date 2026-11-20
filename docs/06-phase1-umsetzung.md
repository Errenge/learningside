# 06 – Phase 1: Umsetzungskonzept (MVP)

> Status: **Vorschlag zur Freigabe** (2026-11-20). Verbindliche Grundlagen:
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

### 1a – Auth & Grundlayout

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

### 1b – Inhaltsmodell & Lesen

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
  Beispiel-Sprache: Entscheidung offen (Vorschlag PHP) – spätestens hier nötig.
- **Tests:** Import-Schema (gültig/ungültig/idempotent), Voter-Sichtbarkeit,
  Markdown escaped Raw-HTML.
- **Abnahme:** LF5-Lektionen nach Import + Review lokal lesbar; Check grün.

### 1c – MC-Übungen & Auswertung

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
  - **`passed` = Score 100** (Vorschlag, siehe Entscheidungen) – transparent
    in der UI erklärt.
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

- **Seiten:** Impressum, Datenschutzerklärung, Nutzungsbedingungen –
  **echte Angaben von Gerde nötig** (Platzhalter bis dahin; Regel D22:
  live vor Öffentlichkeit).
- **Security-Header:** CSP (Importmap/Stimulus-kompatibel, Nonce-Konzept),
  X-Content-Type-Options, Referrer-Policy, Frame-Options; HSTS für Prod.
- **Error-Pages** (404/500, keine Details in Prod, C19), Prod-Smoke-Test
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

## Entscheidungen zur Bestätigung (Gerde)

1. **Bestanden-Regel MC:** Vorschlag `passed` = 100 % (alle richtig);
   Teilpunkte bei Multiple Choice nur als Feedback. Alternative: Schwelle
   z. B. 80 %. (Mastery-Regel ≥ 90 % in Phase 3 bleibt davon unberührt.)
2. **Passwort-Reset schon in 1a?** Vorschlag: ja (ResetPasswordBundle).
3. **Passwort-Policy:** mindestens 10 Zeichen, kein Abgleich mit externen
   Datenbanken (Datensparsamkeit). Einverstanden?
4. **Beispiel-Sprache für LF5-Inhalte:** Vorschlag PHP (passt zum Stack und
   deiner Erfahrung). Spätestens für 1b nötig.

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

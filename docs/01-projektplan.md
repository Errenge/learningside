# 01 – Projektplan

## Vision

Eine öffentlich zugängliche Lernplattform, die Auszubildende strukturiert durch ihre
Ausbildung begleitet – mit Theorie, Übungen, Tests und Fortschrittsverfolgung.
Start: **Fachinformatiker Anwendungsentwicklung**. Danach: weitere Berufe.

## Zielgruppe

- **Primär: die Azubis des Projektinhabers** – Gerde ist **Ausbilder** (nicht
  Azubi) und baut die Plattform für seine Auszubildenden; er ist inhaltlicher
  Reviewer und Admin.
- Auszubildende allgemein (Fachinformatiker AE, später weitere Berufe)
- Ausbilder/Lehrer (verwalten Gruppen/Azubis, erstellen und prüfen Inhalte)
- Öffentlichkeit: Inhalte frei lesbar; Schreiben/Bewerten nur mit Konto

## Inhaltliche Säulen

1. **Schule** – Lernfelder 1–12 nach Rahmenlehrplan (z. B. LF1 Das Unternehmen und
   die eigene Rolle im Betrieb, LF5 Software entwickeln, LF8 Daten systemübergreifend
   bereitstellen …)
2. **Betrieb** – Themen nach Ausbildungsrahmenplan, die der Betrieb vermitteln sollte
   (z. B. Projektarbeit, Dokumentation, Kundenkommunikation, betriebliche Tools/Prozesse)
3. **Prüfungsvorbereitung** – AP1 (Einrichten eines IT-gestützten Arbeitsplatzes) und
   AP2 (Planen eines Softwareproduktes, Entwicklung und Umsetzung von Algorithmen,
   WiSo) – mit **eigenen** Fragen im IHK-Stil, niemals Originalaufgaben kopieren.

## Inhalts-Hierarchie

```
Beruf
 └─ Bereich (Schule | Betrieb)
     └─ Lernfeld / Themenblock
         └─ Lektion (Theorie)
             └─ Aufgaben (Quiz, Freitext, Code, Karteikarten)
 └─ Prüfungssimulation (AP1 / AP2)
```

Jede Lektion/Aufgabe hat eine **stabile ID** (UUID), damit Fortschritt und Bewertungen
auch bei Inhaltsänderungen zuordenbar bleiben.

## Betriebsmodell: Local-first, live-ready (beschlossen)

- Das Projekt bleibt **vorerst komplett lokal** (Entwicklung + Nutzung auf dem
  eigenen Rechner, Git ohne Pflicht-Remote).
- Es wird aber **von Tag 1 an wie ein Produktivsystem gebaut**: volle Sicherheit,
  Migrationen, Seed-Daten, Prod-Konfiguration, keine Local-only-Abkürzungen
  (keine hartkodierten localhost-URLs, alles über Env-Konfiguration).
- **Live-Switch jederzeit möglich** (z. B. Demo im Bewerbungsgespräch):
  EU-Hosting + `.env`-Prod-Werte + Deploy + rechtliche Seiten aktivieren.
- Impressum/Datenschutz/Nutzungsbedingungen werden als Entwürfe vorbereitet,
  sind aber erst **vor Öffentlichkeit** Pflicht (Regeln D).
- Für Demos: Demo-Seed mit Beispielinhalten + Demo-Accounts (Lehrer/Schüler),
  **nur in dev/test-Umgebung** aktivierbar, niemals in Prod.

## Neue Anforderungen (beschlossen, 2026-11-17)

1. **Lehrer/Klassen:** Lehrer legen Klassen an und verwalten Schüler-Accounts
   zentral (Name genügt, keine E-Mail der Schüler). System erzeugt Zugangsdaten
   (Benutzername + Einmal-Passwort); Schüler **müssen** das Passwort beim ersten
   Login ändern. Lehrer sehen Fortschritt der Klasse. Details: `04-datenmodell.md`.
2. **Uploads → Aufgaben:** Jeder (eingeloggte) Nutzer kann Dateien hochladen
   (z. B. Klausur-Foto/PDF). Uploads landen in einem **privaten Eingang** und
   werden von berechtigten Personen (Moderatoren/Lehrer) gesichtet, sortiert und
   bearbeitet. Daraus entstehen manuell oder KI-gestützt neue Übungsaufgaben
   (normaler Content-Workflow mit Review). Uploads sind **niemals öffentlich**.
3. **Inhaltskonzept:** zentrale Datei `docs/05-inhalte.md` (in Arbeit).
4. **IHK-Themenkatalog + Mastery (2026-11-17):** Alle prüfungsrelevanten
   IHK-Themen je Prüfung (AP1/Zwischenprüfung, AP2, WiSo) als Katalog aufnehmen.
   Azubi sieht Themenliste, übt pro Thema; bei **≥ 90 % richtigen Antworten**
   gilt das Thema als „abgeschlossen“ (Schwellenwert konfigurierbar).
   Datenmodell: `04-datenmodell.md` (Exam/ExamTopic/TopicMastery), Umsetzung Phase 3.
5. **Account-Anlage nicht nur für Klassen (2026-11-17):** Auch Ausbilder können
   Azubi-Accounts anlegen – Gruppen sind optional. Zwei Modi:
   (A) pseudonym/verwaltet ohne persönliche Daten (Benutzername + Einmal-Passwort,
   Wechsel beim ersten Login erzwungen), (B) mit Arbeits-E-Mail (Einladungs-Link,
   Azubi setzt eigenes Passwort). Details: `04-datenmodell.md`.
6. **Pilot-Lernfeld: LF5** (beschlossen); Lernfelder 1–12 inkl. 10a–12a gegen
   KMK-Rahmenlehrplan verifiziert (`docs/05-inhalte.md`).
7. **App-Strategie: PWA (2026-11-17):** Die Website wird zur installierbaren
   App (Web-Manifest + Service Worker) auf dem aktuellen Stack – kein
   Stack-Wechsel, kein App Store nötig. Offline-Lernen als Ausbau in Phase 3
   (eigenes Sync-Konzept nötig). Architektur bleibt **API-ready**, damit
   Capacitor-Wrapper oder Native-App später ohne Umbau möglich sind.
   Details: `docs/03-architektur.md`.

**Umsetzungs-Entscheidungen (2026-11-17):**
- Uploads nur für **eingeloggte Nutzer** (alle Rollen, auch verwaltete Schüler)
- Upload→Aufgabe: **erst manuell**, KI-Unterstützung später (Architektur offen)
- Verwaltete Schüler-Accounts: **lernen + melden**, kein öffentliches UGC/Voting
- Phasen-Reihenfolge: Klassen & Uploads (Phase 2) vor Community (Phase 3)

## Phasen

> Reihenfolge **beschlossen** (2026-11-17): Lehrer/Klassen + Uploads (Phase 2)
> vor offener Community/Voting (Phase 3).

### Phase 0 – Planung & technisches Setup (abgeschlossen 2026-11-20)
- [x] Vision, Zielgruppe, Säulen festlegen
- [x] Stack-Entscheidung: Symfony + Twig + MariaDB + Symfony UX
- [x] Regeln, Datenmodell, Workflow dokumentieren
- [x] Local-first/live-ready, Klassen-Verwaltung, Upload-Konzept beschlossen
- [x] Inhaltskonzept angelegt; **Pilot-Lernfeld LF5 beschlossen**; LF1–12 (inkl. 10a–12a) verifiziert
- [ ] Inhaltskonzept finalisieren (weitere Themen/Blöcke, Beispiel-Sprache – Gerde denkt nach)
- [x] Git-Repo initialisieren (lokal; Remote optional)
- [x] Symfony-Skelett + lokale Entwicklungsumgebung (**Docker**: PHP 8.4, nginx, MariaDB 11.8, Mailpit)
- [x] CI-Grundgerüst (Lint, PHPStan, PHPUnit) – `.github/workflows/ci.yml`, aktiv sobald ein Remote existiert
- [x] Abnahme: Startseite HTTP 200, DB verbunden, Tailwind/AssetMapper verdrahtet, `composer check` grün (Exit-Code 0)

### Phase 1 – MVP (öffentlich nutzbar, Inhalte admin-gepflegt) – nächster Schritt

> Umsetzungskonzept: [`docs/06-phase1-umsetzung.md`](06-phase1-umsetzung.md)
> (Increments 1a–1f, Freigabe ausstehend).

- Registrierung/Login mit E-Mail-Verifizierung, Rollen-Grundgerüst
- Inhalte lesen: Beruf → Bereich → Lernfeld → Lektion
- MC-Übungen (Single/Multiple Choice) mit Auswertung + Erklärung
- Fortschritt pro Nutzer (Versuche, bestanden/offen)
- KI-entworfene Startinhalte, **von uns fachlich geprüft**, als Seed-Daten importiert
- Admin-Bereich zur Inhaltspflege
- Impressum, Datenschutzerklärung, Nutzungsbedingungen
- Deploy auf EU-Hosting (Anbieter-Entscheidung fällt am Ende dieser Phase)

### Phase 2 – Lehrer/Ausbilder, Gruppen & Uploads (beschlossen)
- Rollen: Gruppen-Manager (Lehrer/Ausbilder), Moderator
- **Gruppen-Verwaltung (Klasse ODER Azubi-Gruppe, optional):** Gruppe anlegen,
  Azubis anlegen – Modus A: pseudonym per Name (Einmal-Passwort, Anzeige nur
  einmal, Druck-Liste, erzwungener Passwortwechsel beim ersten Login) oder
  Modus B: per Arbeits-E-Mail (Einladungs-Link, Azubi setzt eigenes Passwort);
  Passwort-Reset durch Manager, Accounts deaktivieren
- **Fortschritts-Übersicht** für Manager pro Gruppe/Azubi
- **Upload-System:** Datei-Upload (Bilder/PDF) **nur für eingeloggte Nutzer**,
  private Upload-Queue, Sichtung/Sortierung/Bearbeitung durch Berechtigte,
  **zunächst manuelle** Umwandlung in Aufgaben (KI-Unterstützung später,
  nach Datenschutz-Entscheidung)
- Aufgaben-Editor für Ersteller/Lehrer, Einreich-Workflow (`submitted` → Review)
- Weitere Aufgabentypen: Freitext mit Musterlösung, Karteikarten

### Phase 3 – Community, Prüfung & Wachstum (beschlossen)
- **IHK-Themenkatalog + Mastery-Tracking:** Themenliste je Prüfung (AP1/AP2/WiSo),
  Üben pro Thema, „abgeschlossen“ bei ≥ 90 % (konfigurierbar), transparente Berechnung
- Voting (👍/👎 mit Grund) + automatische Flags + Moderations-Queue + Audit-Log
- „Inhalt melden“-Funktion für alle
- AP1/AP2-Prüfungssimulation (Zeitlimit, Auswertung nach Themen)
- Spaced Repetition (Fälligkeiten für Karteikarten)
- Lehrer-Zuweisungen: Aufgaben mit Frist an Klassen, Auswertungen
- Weitere Berufe (Redaktionelles Modell steht bereits)
- **Daily Fact:** täglich ein kurzer Berufs-Fakt auf der Startseite
  (Konzept: `docs/07-daily-facts.md`)
- **PWA-Ausbau:** Web-Manifest + Service Worker (installierbar, Startbildschirm),
  Offline-Cache für Lektionen/Aufgaben, Sync-Konzept für Offline-Versuche;
  Push-Benachrichtigungen optional (Datensparsamkeit, iOS-Einschränkungen beachten)
- Code-Aufgaben mit automatischer Prüfung (Sandbox, Sicherheitskonzept nötig!)
- Statistiken, Gamification – nur wenn pädagogisch sinnvoll

## MVP-Abgrenzung (bewusst NICHT in Phase 1)

- Kein UGC-Editor, keine Klassen-Verwaltung, keine Uploads (erst Phase 2)
- Kein Voting (erst mit UGC sinnvoll, Phase 3)
- Keine Code-Ausführung/Sandbox
- Keine PWA/Offline-Fähigkeit im MVP (Ausbau Phase 3), keine nativen Apps
- Kein Tracking/Analytics (Datensparsamkeit!)
- Kein öffentliches Deployment (local-first; Live-Switch bleibt jederzeit möglich)

## Erfolgskriterien Phase 1

- Ein Azubi kann sich registrieren, ein Lernfeld durcharbeiten, Übungen lösen
  und seinen Fortschritt sehen – auf Handy und Desktop.
- Alle Inhalte sind fachlich geprüft und quellenmäßig unbedenklich.
- Seite ist öffentlich erreichbar mit Impressum/Datenschutz, HTTPS, EU-Hosting.

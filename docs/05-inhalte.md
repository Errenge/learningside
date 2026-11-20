# 05 – Inhaltliches Konzept

**Status:** Entwurf zur Diskussion – wird mit jeder inhaltlichen Entscheidung fortgeschrieben.
Diese Datei ist die zentrale Referenz dafür, **was** die Plattform lehrt (das **Wie** steht
in `04-datenmodell.md`). Jede Session liest sie vor inhaltlicher Arbeit.

**Perspektive:** Projektinhaber Gerde ist **Ausbilder** (nicht Azubi). Die Plattform
entsteht primär für **seine Azubis**; er ist inhaltlicher Reviewer und Admin.

## Grundsätze

1. **Eigene Formulierungen.** Rahmenlehrplan/Ausbildungsrahmenplan dienen nur als
   Struktur-Referenz. Keine geschützten Texte, keine Original-IHK-Fragen, keine
   fremden Bilder ohne Lizenz.
2. **Jede Lektion:** Lernziele → Theorie mit Beispielen → Übungen mit Erklärung.
3. **Jede Aufgabe:** eindeutige Frage, korrekte Lösung, **Erklärung warum**,
   Schwierigkeit (`easy|medium|hard`), Themenzuordnung.
4. **KI-Entwürfe nie ungeprüft live:** `source: ai` → Review durch Gerde (Ausbilder) → `published`.
5. **Pilot vor Masse:** Erst EIN Lernfeld komplett ausarbeiten (Theorie + Aufgaben),
   Format validieren, dann skalieren.

## Säule 1 – Schule (Berufsschule, Lernfelder)

> ✅ **Verifiziert (2026-11-17)** gegen den KMK-Rahmenlehrplan vom 13.12.2019.
> LF1–9 sind gemeinsame Grundlage aller vier Fachinformatiker-Fachrichtungen,
> LF10a–12a sind AE-spezifisch (3. Lehrjahr). Insgesamt 880 berufsbezogene
> Unterrichtsstunden (320/280/280 je Lehrjahr).

| LF | Offizieller Titel | Lehrjahr | Std. | Schwerpunkt |
|----|-------------------|----------|------|-------------|
| 1 | Das Unternehmen und die eigene Rolle im Betrieb beschreiben | 1 | 40 | Ausbildung, Betrieb, Rechte/Pflichten, Berufsbildung |
| 2 | Arbeitsplätze nach Kundenwunsch ausstatten | 1 | 80 | Hardware, Beschaffung, Kosten, Kundenberatung, Ergonomie/Nachhaltigkeit |
| 3 | Clients in Netzwerke einbinden | 1 | 80 | Netzwerkgrundlagen, IP, Client-Konfiguration, systematische Fehleranalyse |
| 4 | Schutzbedarfsanalyse im eigenen Arbeitsbereich durchführen | 1 | 40 | IT-Sicherheit, Schutzziele, Bedrohungen, Maßnahmen, Dokumentation |
| 5 | Software zur Verwaltung von Daten anpassen | 1 | 80 | Programmierung, Datenbanken, SQL, OOP, Testfälle, Datenschutz |
| 6 | Serviceanfragen bearbeiten | 2 | 40 | Support, Fehleranalyse, Tickets, Kommunikation, Serviceverbesserung |
| 7 | Cyber-physische Systeme ergänzen | 2 | 80 | Embedded/IoT-Grundlagen, Datenflüsse, Schnittstellen, Sensoren |
| 8 | Daten systemübergreifend bereitstellen | 2 | 80 | Datenquellen zusammenführen, Formate, APIs, Bereitstellungskonzept |
| 9 | Netzwerke und Dienste bereitstellen | 2 | 80 | Netzwerkplanung, Server, Dienste, Sicherheit/Wirtschaftlichkeit |
| 10a | Benutzerschnittstellen gestalten und entwickeln | 3 | 80 | UI/UX, Geschäftsprozesse, agile Methoden, Endgeräte, Bibliotheken |
| 11a | Funktionalität in Anwendungen realisieren | 3 | 80 | Datenstrukturen, modulare Komponenten, Schnittstellen, automatisierte Tests/QA |
| 12a | Kundenspezifische Anwendungsentwicklung durchführen | 3 | 120 | Kompletter Softwareauftrag: Anforderungen, Kalkulation, Umsetzung, Präsentation, Doku, Einweisung |

**Quellen:**
- KMK-Rahmenlehrplan (13.12.2019): kmk.org → Berufliche Bildung → Rahmenlehrpläne → Fachinformatiker
- Fachinformatikerausbildungsverordnung (FIAusbV), § 8: gesetze-im-internet.de/fiausbv/__8.html
- Sekundärquelle der Verifikation: ausbildung-in-der-it.de/fachinformatiker/anwendungsentwicklung/lernfelder

## Säule 2 – Betrieb (Ausbildungsrahmenplan + Praxis)

> ⚠️ Gegen den Ausbildungsrahmenplan (2020) abgleichen. Betriebliche Inhalte sind
> generisch formuliert (Best Practices), da jeder Betrieb anders arbeitet.

| Block | Themen |
|-------|--------|
| B1 Berufsbildung & Arbeitswelt | Berufsbildung, Arbeits- und Tarifrecht, Aufbau/Organisation des Ausbildungsbetriebs |
| B2 Sicherheit & Nachhaltigkeit | Arbeitssicherheit, Gesundheitsschutz, Umweltschutz, Nachhaltigkeit im IT-Alltag |
| B3 Projektarbeit & Methoden | Projektmanagement (klassisch/agil), Arbeitsabläufe planen, Dokumentation, Kundenkommunikation, Präsentation, technisches Englisch |
| B4 Entwicklungspraxis | Git/Versionierung, Code-Reviews, Testing/QA, CI/CD-Grundlagen, Clean Code, Requirements Engineering |
| B5 Daten & Systeme im Betrieb | DB-Design/SQL, Schnittstellen/APIs, Deployment-Grundlagen, technische Dokumentation |

## Säule 3 – Prüfungsvorbereitung (IHK)

- **AP1 / Zwischenprüfung** „Einrichten eines IT-gestützten Arbeitsplatzes“
  (nach ~18 Monaten). Verifiziert: LF1–6 sollen laut KMK **vor AP1** unterrichtet
  werden; rechtlich maßgeblich ist § 8 FIAusbV (Inhalte der ersten 18 Monate,
  Berufsbildpositionen § 4 Abs. 2 Nr. 1–7 + entsprechender Berufsschulstoff).
- **AP2**: „Planen eines Softwareproduktes“, „Entwicklung und Umsetzung von
  Algorithmen“, „Wirtschafts- und Sozialkunde“. LF12a übt den kompletten
  Kundenauftrag – die betriebliche IHK-Projektarbeit hat eigene Anforderungen
  (Projektantrag, Projektarbeit, Dokumentation) und ist davon zu unterscheiden.
- Eigene Fragen im IHK-Stil, thematisch den Lernfeldern zugeordnet;
  Simulation mit Zeitlimit (Phase 3).

### IHK-Themenkatalog + Mastery-Tracking (beschlossen, 2026-11-17)

**Anforderung des Projektinhabers:** Alle IHK-Themen, die in der jeweiligen
Prüfung vorkommen können, werden grob aufgenommen. Der Azubi kann sich eine
**Liste aller Themen** z. B. zur Zwischenprüfung anzeigen lassen, pro Thema
Übungsaufgaben durchführen und das Thema bei **≥ 90 % richtigen Antworten als
„abgeschlossen“** anzeigen lassen.

Konzept:
- **Themenkatalog je Prüfung** (AP1, AP2-Teile, WiSo): strukturierte Themenliste,
  abgeleitet aus Ausbildungsrahmenplan/Rahmenlehrplan und offiziellen
  Prüfungskatalogen der IHKs (nur Themen-Struktur/Titel, **keine** Originalfragen).
- Jedes Katalog-Thema ist mit Lernfeldern/Lektionen und einem **Aufgabenpool**
  verknüpft; von dort direkt „Üben“ möglich.
- **Mastery-Regel (Vorschlag zur Bestätigung):** Thema gilt als abgeschlossen,
  wenn alle Aufgaben des Pools mindestens einmal bearbeitet wurden **und** der
  Schnitt der besten Versuche ≥ 90 % ist. Schwellenwert konfigurierbar
  (Default 90 %). Berechnung ist für den Azubi transparent einsehbar.
- Themenliste zeigt Status: offen / in Arbeit / ✓ abgeschlossen (+ Prozent).
- Datenmodell: siehe `04-datenmodell.md` (Exam, ExamTopic, TopicMastery).
- Phase: 3 (Prüfungsbereich); Datenmodell wird von Anfang an vorbereitet.

## Aufgabentypen

| Typ | Phase | Auswertung |
|-----|-------|------------|
| MC Single/Multiple Choice | 1 | automatisch, Erklärung Pflicht |
| Freitext mit Musterlösung | 2 | Selbstvergleich + Musterlösung |
| Karteikarten (Spaced Repetition) | 2/3 | Selbstbewertung |
| Code-Aufgaben | 3 | Sandbox nötig – eigenes Sicherheitskonzept |
| Upload → Aufgabe (Foto/PDF, z. B. Klausur) | 2 | entsteht aus Upload-Queue, zunächst manuell (KI später) |

## Produktions-Workflow für Inhalte

1. Thema aus Priorisierungsliste wählen
2. KI-Entwurf als YAML nach Schema (`content/`, siehe `04-datenmodell.md`)
3. Schema-Validierung beim Import (`app:content:import`)
4. **Fachliches Review durch Gerde** – Checkliste: sachlich korrekt? vollständig?
   eindeutige Lösungen? gute Erklärungen? rechtlich unbedenklich?
5. Import als `submitted` → nach Review `published`

## Priorisierung

1. **Pilot: LF5** (Software zur Verwaltung von Daten anpassen) – ✅ **beschlossen
   (2026-11-17)**. Kern der AE, passt zur PHP/SQL-Erfahrung des Projektinhabers.
2. LF8 (Daten systemübergreifend) + B4 (Entwicklungspraxis)
3. LF4 (Sicherheit) + B3 (Projektarbeit)
4. Weitere LF/Blöcke, dann AP1-Themenkatalog, später AP2
   (Gerde denkt über weitere Schritte/Themen nach – Liste wird fortgeschrieben)

## Offene inhaltliche Fragen

- [x] Welches Lernfeld als Pilot? → **LF5 (beschlossen)**
- [ ] Programmiersprache für Code-Beispiele? (Vorschlag: PHP – passt zum Projekt;
      später sprachneutral erweiterbar, da Schulen unterschiedliche Sprachen nutzen)
- [ ] Tiefe: Grundlagen vs. AP-Niveau → beides, über Schwierigkeit getaggt
- [x] LF10–12-Titel + AP1-Abdeckung verifiziert (KMK-Rahmenlehrplan, § 8 FIAusbV)
- [x] Sortierung/Kategorisierung von Uploads: **manuell durch Berechtigte**
      (beschlossen); KI-gestütztes Tagging später
- [ ] Mastery-Regel bestätigen: alle Aufgaben ≥ 1× bearbeitet + Schnitt der
      besten Versuche ≥ 90 % (Default, konfigurierbar)
- [ ] IHK-Themenkataloge gegen offizielle Prüfungskataloge der IHK abgleichen
      (vor Produktion der Katalog-Inhalte)

# 07 – Daily Fact (Konzept)

> Status: **Vorschlag** (2026-12-10). Noch keine Umsetzung.

## Ziel

Jeden Tag ein kurzer, lehrreicher **Fakt zum Beruf** (Start: FIAE) – auf der
Startseite sichtbar, ohne Zusatzaufwand für Azubis.

## Umfang (Vorschlag)

- **Ein globaler „Fakt des Tages"** pro Beruf (deterministisch aus Datum +
  Beruf gewählt) – gleicher Fakt für alle, einfach zu prüfen.
- Optional später: personalisierte Rotation (jeder sieht andere Reihenfolge).
- Länge: max. ~2 Sätze (100–160 Zeichen), mit Quellenangabe.
- Keine Push-Benachrichtigung (Phase 3, PWA).

## Datenmodell (Vorschlag)

`DailyFact`
- `id` (UUID), `profession` (FK, nullable = alle Berufe)
- `text` (string, max. 300), `source` (string, Pflicht: eigene Formulierung,
  Quelle als Kurzangabe), `sourceUrl` (optional)
- `status` (ContentStatus: `submitted` → `published`, wie alle Inhalte)
- `createdBy`, `reviewedBy`, `reviewedAt`, `createdAt`
- `active` (bool)

Auswahl: `hash('crc32b', datum . beruf) % anzahl` über die aktiven,
veröffentlichten Facts → stabil pro Tag, kein Zufalls-Speicher nötig.

## Regeln

- Eigene Formulierungen, keine kopierten Texte (Regel D24); Quelle angeben.
- KI-Entwürfe: `source: ai`, Status `submitted`, menschliches Review vor
  `published` (Regel E28).
- Kein Personenbezug, keine Werbung.

## Anzeige

- Startseite: kleine Karte „Fakt des Tages" (mit Link „Alle Fakten").
- `/fakten`: Liste der veröffentlichten Fakten (paginiert).

## Offene Fragen an Gerde

1. Global pro Beruf oder personalisiert?
2. Redaktion: nur du (Admin) oder später auch Lehrer/Ausbilder?
3. Sollen Fakten auch als kleine Quizfrage erscheinen („Wusstest du?")?

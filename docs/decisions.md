# Entscheidungsprotokoll

Append-only: Einträge werden bei späteren Korrekturen ergänzt/markiert, nicht stillschweigend überschrieben.

## 2026-12-28 – Übungsblöcke/Zufallsreihenfolge gegen Wiederholung bis 100 %

- **Entscheidung (vorgemerkt):** Für Lehrer/Ausbilder soll es später Übungsblöcke
  bzw. Zuweisungen geben, bei denen eine Reihe von Aufgaben als Block bearbeitet
  wird; Reihenfolge/Aufgabenauswahl sollen zufällig sein bzw. verhindern, dass
  Azubis eine Aufgabe einfach beliebig oft wiederholen, bis sie 100 % erreicht
  haben. Noch nicht in Phase 1 umsetzen, sondern vor Phase 2/3 konzeptionell
  ausarbeiten.
- **Kontext/Grund:** Aktuell kann eine Aufgabe beliebig oft direkt hintereinander
  bearbeitet werden, bis der Bestscore 100 % ist. Bei Lehreraufträgen lädt das
  zum „Sich-selbst-Betrügen“ ein, auch wenn es nur den eigenen Lernfortschritt
  betrifft.
- **Alternativen:** Versuchslimit pro Aufgabe, Cooldown/Sperrzeit, Aufgabenpool
  mit zufälliger Auswahl, feste Blöcke mit zufälliger Reihenfolge.
- **Konsequenzen:** Die Phase-1-Regel „passed = mindestens ein Versuch mit 100 %“
  bleibt unverändert. Spätere Übungsblöcke/Zuweisungen brauchen neue Entities
  und Workflow (z. B. Assignment/ExerciseBlock) sowie eine Entscheidung zu
  Versuchslimits/Wiederholungen.

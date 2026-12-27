# Retour-Kistenmodal

Die frühere Dual-Panel-Packliste (`ActivityPackListTab`, `packStepUi`) ist entfernt; die Packliste ist die [Material-Journey](./newUI/README.md). Fachliche Regeln: [pack-workflow-rules.md](./pack-workflow-rules.md).

## Retour-Kistenmodal (`PackReturnCrateModal.vue`)

Beim Retour-Check einer Kiste in der Packliste (`MaterialReturnCrateSheet`) gilt getrennte UI pro Zeilentyp:

| Zeilentyp | UI | Buchung |
|-----------|-----|---------|
| **Verbrauchsmaterial** | Materialzeile, Hinweis «Verbrauch offen» / «Verbrauch erfasst», Button «Verbrauch buchen» — **keine** Checkbox, **kein** Retour-+/− | `ActivityConsumptionModal`; das Kistenmodal bleibt offen. **Camp/Event:** kein Inline-+/− und kein Auto-Modal beim Retour-Pfeil auf Transport-Stufen — nur Button. Inline-Quick nur Quick-Profil «Am Event → Retour». |
| **Übriges Material** | Checkbox, Retour-Menge (+/−), bei Differenz Verlust/Reparatur (Wizard mit Vorfüll-Menge) | Retour über Primary «Retour buchen» |

**Submit-Regel:** «Retour buchen» ist deaktiviert, solange Verbrauchszeilen mit offenem Verbrauch (`consumptionOpen > 0`) existieren.

Logik: `frontend/src/composables/useMaterialJourneyReturnCrate.ts`.

---

## Verwandte Docs

| Thema | Datei |
|--------|--------|
| Material-Pipeline / Pack-Stufen | [material-pipeline.md](./material-pipeline.md) |
| Einheitliche Pack-Regeln | [pack-workflow-rules.md](./pack-workflow-rules.md) |
| Regel-Matrix (Code) | `frontend/src/components/activities/packWorkflowRules.ts` |
| Phys.-Kombi Einlagern-Checkliste | `PackPhysComboStoreChecklistModal.vue` |
| Aktivitäts-Status | [status.md](./status.md) |
| Wiederverwendbare Bausteine | [wiederverwendbare-komponenten.md](../wiederverwendbare-komponenten.md) |

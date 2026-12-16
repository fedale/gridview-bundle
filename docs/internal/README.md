# Internal plans

Working plans and design notes for the bundle's maintainers. This isn't user documentation: the
user guides are the numbered files in [`docs/`](..), and the usage primer for coding agents is
[`docs/agents.md`](../agents.md).

Keep a plan here while it has open work or records a decision that the code doesn't explain.
Once a plan is fully implemented and its rationale lives in the code comments or the guides,
remove it. Git history keeps it.

## Open work

None at the moment.

## Reference

| File | Status | Why it's kept |
|---|---|---|
| [`METADATA-DRIVEN-feedback.md`](METADATA-DRIVEN-feedback.md) | All items done | The consumer-side context of the 1.3 fixes |
| [`DATA-SOURCE-CONTRACT-proposal.md`](DATA-SOURCE-CONTRACT-proposal.md) | Implemented in 1.3 | Why the bundle pulls data while the calendar bundle has it pushed |
| [`DATA-SOURCE-CONTRACT-plan.md`](DATA-SOURCE-CONTRACT-plan.md) | Implemented in 1.3 | Deviations from the plan, with their reasons |

## Retired plans

These were removed once implemented. To read one, check it out from the commit listed next to it,
for example `git show 2d0c28f:docs/internal/INFINITE-SCROLL-plan.md`.

| File | Commit | What it covered |
|---|---|---|
| `IDE-DISCOVERABILITY-plan.md` | `53e0f9c` | Discoverability of the array column API: the `ColumnType`/`FilterType`/`ControlType` enums, the `ColumnSpec` PHPStan shape, the fluent builders and the JSON Schema of the YAML configuration |
| `ROADMAP-wt-crud-parity.md` | `2d0c28f` | The original roadmap to a CRUD grid on Turbo and Stimulus: phases 0–7 (live filters, bulk actions, inline edit, CRUD dialogs, export, user preferences, column types, theming, i18n) |
| `HOW-TO-CONTINUE.md` | `2d0c28f` | Handoff notes for that roadmap |
| `FASE7-rifiniture-plan.md` | `2d0c28f` | The type system modeled on Twenty CRM field types, theming tokens and i18n |
| `INFINITE-SCROLL-plan.md` | `2d0c28f` | Server-side infinite scroll through Turbo Stream `append` |
| `GROUPING-LAZY-plan.md` | `2d0c28f` | Lazy row grouping: the `?_children=` endpoint and the child count badge |

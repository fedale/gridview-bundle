# Internal plans

Working plans and design notes for the bundle's maintainers. This isn't user documentation: the
user guides are the numbered files in [`docs/`](..), and the usage primer for coding agents is
[`docs/agents.md`](../agents.md).

Keep a plan here while it has open work or records a decision that the code doesn't explain.
Once a plan is fully implemented and its rationale lives in the code comments or the guides,
remove it. Git history keeps it.

## Open work

### JSON Schema for the YAML configuration

Phase 3 of [`IDE-DISCOVERABILITY-plan.md`](IDE-DISCOVERABILITY-plan.md). The JSON Schema of the
grid options already exists at runtime (`GridOptionsSchema::toJsonSchema()`, printed by
`gridview:capabilities optionsSchema`), but nothing hands it to an editor: the presets in
`config/packages/gridview.yaml` (`defaults` and `gridviews.<id>`, see
[`docs/11_configuration.md`](../11_configuration.md)) get no completion or validation. What's left
is a schema of that file's shape built around the options schema, a way to write it to disk (a
shipped file, or a command for the application's own registries), and the
`yaml-language-server` header in the guide.

### Composite column types (deferred)

Designed alongside the type system but not built, because no host has a real multi-field value
yet. Today these are composed with a `value` closure, or shown as separate scalar columns
(`tel`, `currency` on a scalar amount with `format.currency`).

The design, should a host need it:

- Being composite is a capability, not a branch of the type tree: a `CompositeValueTrait` reads
  the sub-fields named in a `format.fields` map, so any type can opt in. An
  `AbstractCompositeType` base sits next to the scalar types.
- `FullNameType` composes first and last name.
- `AddressType` composes street1, street2, city, state, country and postal code.
- `PhoneType` composes number, country code and calling code, rendered as a `tel:` link.
- `CurrencyType` could gain an amount + currency-code variant; today it extends `NumberType` on a
  scalar field.
- Editing composites needs dedicated controls; the CRUD form and inline edit are out of scope
  until then.

Like any new type, each one needs its registry entry, its `ColumnType` enum case and its fluent
builder.

## Reference

| File | Status | Why it's kept |
|---|---|---|
| [`IDE-DISCOVERABILITY-plan.md`](IDE-DISCOVERABILITY-plan.md) | Phases 1, 2 and 4 done; phase 3 open | Plan for the open phase |
| [`METADATA-DRIVEN-feedback.md`](METADATA-DRIVEN-feedback.md) | All items done | The consumer-side context of the 1.3 fixes |
| [`DATA-SOURCE-CONTRACT-proposal.md`](DATA-SOURCE-CONTRACT-proposal.md) | Implemented in 1.3 | Why the bundle pulls data while the calendar bundle has it pushed |
| [`DATA-SOURCE-CONTRACT-plan.md`](DATA-SOURCE-CONTRACT-plan.md) | Implemented in 1.3 | Deviations from the plan, with their reasons |

## Retired plans

These were removed once implemented. To read one, check it out from commit `2d0c28f`, for example
`git show 2d0c28f:docs/internal/INFINITE-SCROLL-plan.md`.

| File | What it covered |
|---|---|
| `ROADMAP-wt-crud-parity.md` | The original roadmap to a CRUD grid on Turbo and Stimulus: phases 0–7 (live filters, bulk actions, inline edit, CRUD dialogs, export, user preferences, column types, theming, i18n) |
| `HOW-TO-CONTINUE.md` | Handoff notes for that roadmap |
| `FASE7-rifiniture-plan.md` | The type system modeled on Twenty CRM field types, theming tokens and i18n |
| `INFINITE-SCROLL-plan.md` | Server-side infinite scroll through Turbo Stream `append` |
| `GROUPING-LAZY-plan.md` | Lazy row grouping: the `?_children=` endpoint and the child count badge |

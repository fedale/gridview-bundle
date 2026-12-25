# Export & Saved Searches

## Export

Exports respect the **current filters, global search and sort** (the data provider is
re-run without pagination) and the **export columns** — those flagged `exportable`, else the data
columns the grid shows, narrowed to [what the user is actually
looking at](#the-file-matches-the-screen).
Built-in formats (all native PHP, no extra dependency): **CSV** (`csv`), **Excel** (`xlsx`, a real
Office Open XML file), **PDF** (`pdf`, a paginated Helvetica table) and **JSON** (`json`). The set is
**extensible** — implement `ExporterInterface` and the service is auto-registered (no config),
appearing in the export menu and selectable via `?format=<key>`.

| Format | `?format=` | Extension | Notes |
| --- | --- | --- | --- |
| CSV | `csv` | `.csv` | UTF-8 with BOM (so Excel reads the UTF-8 correctly); HTML values flattened to text |
| Excel | `xlsx` | `.xlsx` | A real Office Open XML file (via `ZipArchive`), bold header row, [numbers as numbers](#numbers-in-excel). Without the `zip` extension it falls back to CSV |
| PDF | `pdf` | `.pdf` | A minimal hand-written PDF (A4 landscape, Helvetica core font), paginated table with column truncation. For complex reports use a host-app exporter (dompdf, wkhtmltopdf, …) |
| JSON | `json` | `.json` | Array of objects, one key per column attribute (falling back to the label) |

All cell values are **flattened to plain text** (HTML stripped), consistently across
formats, by `Export\CellText`: a currency column is exported with its rendered string. HTML
a cell renders (a `Twig\Markup`: column types, value closures returning one) also has its
entities decoded, so `Rossi &amp; Co` is exported as `Rossi & Co`; a plain string is not HTML
and keeps its text as it is, tags aside (`5 < 6` and `Ada <ada@example.com>` stay whole). A host
exporter can call `CellText::of()` to do the same.

### Numbers in Excel

In an Excel file, a cell is a number when its column is one, not when its text looks like one. So
`1.234`, as an Italian reader sees 1234, isn't written as 1.234, and the postal code `00184` keeps its zeros:

- A `number` column writes its raw value, with all its decimals, whatever its `decimals` or locale draw.
- A `number` column with a `formatter` or a `renderer` writes the text they draw, because they may be
  there to hide the number. Add `exportRaw` if they only change its look (see below).
- Any other column writes a number when it draws an `int` or a `float`, and text otherwise. A numeric
  string is text: give a column holding decimals as strings, as Doctrine's `decimal` does, the `number`
  type if you want to add them up.
- A `money` or a `percent` column writes its text, which holds the currency or the `%`.
- A `value` closure draws the whole cell: return an `int` or a `float` from it for a number.

```php
NumberColumn::new('seats')
    ->formatter(fn ($value) => number_format((float) $value, 0, ',', '.'))
    ->exportRaw(),                              // Excel gets 1234, not "1.234"

NumberColumn::new('salary')
    ->formatter(fn ($value) => '•••'),          // Excel gets "•••", as the screen does
```

> **Warning:** `exportRaw` writes the unformatted value in the file. Never set it on a column whose
> formatter masks, rounds or leaves out something the reader isn't meant to see.

In the array style, the key is `'exportRaw' => true`. CSV and PDF files always hold the text.

A column type of your own is exported as a number when it implements
`Column\Type\NumericTypeInterface`. A type extending `NumberType` is exported as text until it has its own
`toNumber()`, which can return `self::numberOf($value)`. A column class of your own does
the same with `Contract\NumericCellInterface`, which a host exporter can ask too.

To add a format, all you need is a class implementing `ExporterInterface`:

```php
// app/src/Export/XmlExporter.php
class XmlExporter implements \Fedale\GridviewBundle\Export\ExporterInterface
{
    public function getKey(): string   { return 'xml'; }
    public function getLabel(): string { return 'XML'; }
    public function export(iterable $rows, iterable $columns, array $context = []): Response { /* … */ }
}
```

Wire it: there's nothing to register. The exporter is auto-discovered, so it shows
up in the menu on its own, and `AbstractGridController` already ships the `/export`
action and auto-wires the menu URL and format list (`integration.export`). You only
need the `{export}` token in your toolbar — CRUD grids include it by default:

```php
protected function viewConfig(): array
{
    return ['options' => ['display' => ['layout' => ['toolbar' => '{addButton} {export}']]]];
}
```

The `{export}` link carries the current querystring, so the download reflects the active filters
and the global search term (before 1.3 the export ignored the global search).
Mark columns with `exportable => true` to restrict the export to a subset.

### The file matches the screen

Column visibility and column order are client-side: the user hides three columns
and drags a fourth, and the server never hears about it. Left alone, the export
would hand back every column in declaration order — a file that looks nothing like
the table it was downloaded from.

So the export link reports the current column state. On click, the
`gridview-export` Stimulus controller appends `cols=` with the keys of the columns
the grid is drawing, in the order it draws them, read from the rendered DOM; the
`/export` action then selects and orders the columns to match. It works the same in
the card and list views, where the columns on screen are the ones the per-view axis
left in (see [Per-view visibility](02_columns.md#per-view-visibility-onlyinviews--hideinviews)).

Two rules keep it predictable:

- **A column that can appear in the grid is exported only when it is on screen.**
  Hidden by the "Columns" menu, or absent from the current renderer — same outcome.
- **A column that never appears in the grid is always exported.** An `exportable`
  column kept out of the index — an internal code meant for the file alone — has no
  cell to be reported from, so it is kept and appended after the on-screen ones.

The write-side fields follow from the second rule's premise: a column declared
`onlyOnForm()` or `onlyOnShow()` is not part of the default export set at all. A
slug, a rich-text body or an upload path exists for the form, not for the file.
Flag it `exportable` to put it back.

Turn the whole thing off per grid to always export the full configured set:

```php
protected function viewConfig(): array
{
    return ['export' => ['followsUi' => false]];
}
```

> **Upgrading an existing app?** `gridview-export` is a new Stimulus controller, and
> `composer update fedale/gridview-bundle` is all it takes: Flex rewrites
> `assets/controllers.json` from the bundle's own `package.json` and adds the entry
> enabled. Updating the files in place without running Composer leaves the
> controller unregistered — nothing breaks, the links simply carry no column state
> and the export falls back to the full set.

### Limiting the formats per grid

By default every grid offers **all** registered exporters. To limit them for a specific
grid (and also fix their order in the menu), set the `export.formats` config in the
controller with an allow-list of keys — unknown keys are ignored, and `null` means "all":

```php
final class CustomerController extends AbstractGridController
{
    protected function viewConfig(): array
    {
        return [
            'export' => ['formats' => ['csv', 'pdf']],  // CSV and PDF only, in this order
        ];
    }
}
```

The allow-list applies to both the **menu** and the `export` **action**: an excluded
format isn't reachable even by forcing `?format=<key>` by hand (it returns a 404).

For more dynamic logic (e.g. different formats per user/role), override
`exportFormats()` directly, which returns the ordered list of `ExporterInterface`:

```php
protected function exportFormats(): array
{
    $all = $this->exporters()->all();              // ['csv' => …, 'xlsx' => …, 'pdf' => …, 'json' => …]

    return $this->isGranted('ROLE_ADMIN')
        ? array_values($all)                        // admin: all of them
        : array_values(array_intersect_key($all, array_flip(['csv'])));  // others: CSV only
}
```

If instead you build the menu by hand (a custom controller, outside
`AbstractGridController`), filter the `formats` array passed in `options.integration.export`
yourself with the same criterion. `GridExportResponder::formats()`, described below, applies it
for you.

### Exporting a grid built outside a grid controller

A grid you build at runtime — with `GridviewBuilderFactory` in your own controller, say, over a
`GridDataSourceInterface` — has no inherited `/export` action. Inject `GridExportResponder` and
let it answer the request. It does what `AbstractGridController::export()` does: it reads
`?format=` (CSV when absent), returns a 404 for a format outside the allow-list, narrows and orders
the columns to the page's `cols=`, and returns the exporter's download.

```php
use Fedale\GridviewBundle\Export\GridExportResponder;

#[Route('/reports/{report}/export', name: 'report_export', methods: ['GET'])]
public function export(string $report, Request $request, GridExportResponder $exports): Response
{
    $grid = $this->reportGrids->create($report);   // your own Gridview factory

    return $exports->respond($request, $grid, filename: $report, formats: ['csv', 'xlsx']);
}
```

`formats` is the same allow-list as `export.formats` (omit it, or pass `null`, to offer every
exporter); `followsUi: false` ignores `cols=` and always exports the full configured set.

Build the menu from the same list so the menu and the action can't disagree:

```php
$formats = array_map(
    static fn($exporter) => ['key' => $exporter->getKey(), 'label' => $exporter->getLabel()],
    $exports->formats(['csv', 'xlsx']),
);
// → options.integration.export: ['url' => …, 'formats' => $formats, 'followsUi' => true]
```

When the offered formats aren't an allow-list of keys — computed per user, for instance — pick the
exporter yourself and hand it over:

```php
$exporter = $exports->pick($request, $this->formatsFor($this->getUser()));   // 404 if not offered

return $exports->export($exporter, $request, $grid, 'invoices');
```

## Saved searches & selections

Users can save the current **filters** (querystring) and **row selections** under a name and
re-apply them. Persistence is client-side and **pluggable** via `assets/preferences.js`:

```js
// Default: localStorage (persistent, per-browser), scoped per route.
// To back it with your API instead, set this before the controllers connect:
window.gridviewPreferenceProvider = {
    load(scope, bucket) { /* return Array */ },
    save(scope, bucket, items) { /* persist */ },
};
```

**Saved searches** — add the `{savedSearch}` token (e.g. in the toolbar). The
`gridview-saved-search` controller saves `window.location.search` under a name and re-applies it
with `Turbo.visit`. Bucket `searches`, items `{ name, query }`.

**Saved selections** — with a `checkbox` column the header dropdown gains *Save selection…* and a
list of saved sets. `gridview-selection` stores the selected ids (bucket `selections`,
`{ name, ids }`, max 5000) and reloads them into the selection on demand.

Both are scoped by `window.location.pathname` and need no new backend endpoints.

**Naming** — instead of `window.prompt`, a small built-in modal (`assets/prompt-modal.js`, a
Promise-based `promptModal({title, label, value})`) collects the name, pre-filled with a sensible
default built from the translated label prefix, the localized date and an index —
`<saved.label> <date> (<n>)` for searches (n = next index) and `<selection.label> <date> (<n>)` for
selections (n = number of selected rows). Enter confirms, Escape / backdrop cancels.

**Column reorder** — set `reorderColumns => true` to make toggleable column headers draggable
(native HTML5 drag-and-drop). `gridview-column-order` reorders the `<th>` and every row's `<td>` by
their `data-col-key` (the column attribute) and persists the order via the preference provider
(bucket `columnOrder`), re-applying it on connect — so it survives Turbo refreshes. Purely cosmetic
(client-side); structural columns (checkbox/actions) stay put.

---

[← Previous: DetailView (single record)](09_detail-view.md) · [Documentation index](index.md) · [Next: YAML Configuration →](11_configuration.md)

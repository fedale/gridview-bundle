# Columns

Each item in the `$columns` array can be a **fluent builder**, a **string
shorthand** or a **full array definition**. All three produce the same column
spec, so you can mix them freely in one `buildColumns()`.

## Fluent builder API

The fluent builders give you IDE autocomplete, go-to-definition and static
analysis: one class per column type in the `Fedale\GridviewBundle\Column\Config`
namespace, each created with `::new()` and configured with chained methods. This
is the recommended way to declare columns.

```php
use Fedale\GridviewBundle\Column\Config\ActionColumn;
use Fedale\GridviewBundle\Column\Config\BooleanColumn;
use Fedale\GridviewBundle\Column\Config\CheckboxColumn;
use Fedale\GridviewBundle\Column\Config\MoneyColumn;
use Fedale\GridviewBundle\Column\Config\NumberColumn;
use Fedale\GridviewBundle\Column\Config\RelationColumn;
use Fedale\GridviewBundle\Column\Config\SelectColumn;
use Fedale\GridviewBundle\Column\Config\TextColumn;

protected function buildColumns(): array
{
    return [
        CheckboxColumn::new(),
        NumberColumn::new('id')->label('Id')->sortable()->filterNumber(),
        TextColumn::new('title')->label('Title')->sortable()
            ->filterText()->required(),
        MoneyColumn::new('price')->currency('EUR')->decimals(2)->sortable(),
        SelectColumn::new('status')->label('Status')->sortable()
            ->enum(PostStatus::class, required: true),
        BooleanColumn::new('isFeatured')->label('Is featured')->sortable()
            ->filterBoolean()->required(),
        RelationColumn::new('author')->label('Author')->relation(User::class),
        ActionColumn::new()->label(false),
    ];
}
```

### Shared methods

Every builder inherits these from `AbstractColumnConfig`:

| Method | Maps to spec key |
|--------|------------------|
| `label(string\|bool)` | `label` |
| `sortable(bool = true)` / `notSortable()` | `sortable` |
| `visible(bool\|Closure)` | `visible` |
| `active(bool\|array\|Closure)` | `active` |
| `priority(int)` | `priority` |
| `exportable(bool = true)` | `exportable` |
| `editable(bool\|array = true)` | `editable` |
| `batchUpdate(bool = true)` | `batchUpdate` |
| `showInDeleteConfirm(bool\|array = true)` | `showInDeleteConfirm` |
| `footer(string\|array\|Closure)` | `footer` |
| `value` / `valueGetter` / `formatter` / `renderer` | the pipeline overrides |
| `format(array)` | `format` (merged) |
| `filter(bool\|string\|array\|FilterType)` | `filter` |
| `filterText(bool $trim = true)`, `filterNumber()`, `filterBoolean()`, `filterDate()`, `filterTime()`, `filterChoice()` | `filter` shortcuts (`filterTime()`: the date filter over times of day) |
| `filterRelation(?array $choices, ?string $ajaxUrl, ?bool $multiple, ?bool $searchable, ?string $optionLabel, ?string $optionValue, ?int $controlsThreshold, array $options = [])` | `filter` (type `relation` plus its `options`; every argument is optional) |
| `control(bool\|string\|array\|ControlType)` | `control` |
| `required(bool = true)` | `control.required` (creates the control if absent) |
| `onlyOnIndex()`, `onlyOnShow()`, `onlyOnForm()`, `onlyOnCreate()`, `onlyOnUpdate()` | `active` (restrict to one context) |
| `hideOnIndex()`, `hideOnShow()`, `hideOnForm()`, `hideOnCreate()`, `hideOnUpdate()` | `active` (hide from one context) |
| `onlyInViews(string ...$views)` | `views` (restrict to some data renderers) |
| `hideInViews(string ...$views)` | `hideInViews` (hide from some data renderers) |

Anything without a dedicated shortcut still accepts the raw array — e.g.
`->filter(['type' => 'text', 'options' => ['trim' => false]])` or
`->control(['type' => 'integer', 'required' => true])` — so the builders never
remove capability.

### Type-specific sugar

| Builder | Extra methods |
|---------|---------------|
| `MoneyColumn` | `currency(string)`, `decimals(int)`, `currencyField(string)` — see [Composite types](#composite-types--one-value-from-several-fields) |
| `FullNameColumn` | `fields(first:, last:, middle:)`, `lastFirst()` |
| `AddressColumn` | `fields(street1:, street2:, city:, state:, postalCode:, country:)`, `lines(array)`, `multiline(bool)`, `separator(string)` |
| `PhoneColumn` | `fields(callingCode:, countryCode:, number:)` |
| `NumberColumn`, `PercentColumn` | `decimals(int)` |
| `NumberColumn` | `exportRaw(bool = true)` — see [Numbers in Excel](10_export.md#numbers-in-excel) |
| `DateColumn`, `DatetimeColumn`, `TimeColumn` | `pattern(string)` |
| `BooleanColumn` | `labels(string $true, string $false)` |
| `SelectColumn`, `MultiSelectColumn` | `enumClass(string)`, `enum(string $class, bool $required = false)`, `choices(array)` — both `enum()` and `choices()` also fill the choice filter's option list (see [`choice`](04_filtering.md#choice)) |
| `RelationColumn` | `targetClass(string)`, `choiceLabel(string)`, `relation(string $class, ?string $choiceLabel = null, bool $required = false)` |
| `VirtualColumn` | `from(array $sources, string $separator = ' ')` — see [Virtual columns](#virtual-columns--one-to-read-several-to-write) |

`RelationColumn::relation()` derives the relation filter, the relation control
and a default display closure (`$data['author']['name'] ?? $data['author']['id']`)
in one call; pass your own `->value(...)` to override the closure.

There is one builder for every column type (`TextColumn`, `UuidColumn`,
`HtmlColumn`, `JsonColumn`, `BadgeColumn`, `ColorColumn`, `CountryColumn`, …) plus
the structural `ActionColumn`, `CheckboxColumn` and `SerialColumn`. The maker can
scaffold this style for you with `make:gridview:crud --fluent`
(see [CRUD](08_crud.md)).

## String shorthand

```php
$columns = [
    'id',           // renders $data['id'], header label = "id"
    'name',
    'email',
];
```

The shorthand format also accepts `attribute:twigFilter:label`:

```php
$columns = [
    'code:raw:Product Code',   // attribute=code, twigFilter=raw, label="Product Code"
];
```

## Full array definition

```php
$columns = [
    [
        'attribute' => 'email',
        'label'     => 'E-Mail',
        'value'     => function (array $data, int $index, ColumnInterface $column): string {
            return '<a href="mailto:' . $data['email'] . '">' . $data['email'] . '</a>';
        },
        'twigFilter' => 'raw',
        'visible'    => true,
        'filter'     => ['type' => 'text'],
    ],
];
```

| Key | Type | Default | Description |
|-----|------|---------|-------------|
| `attribute` | `string` | — | Field name in the data row (supports dot-notation: `profile.fullname`) |
| `label` | `string` | Same as `attribute` | Column header text |
| `value` | `Closure\|string\|null` | `null` | Full-cell override; closure receives `($data, int $index, $column)`. **Short-circuits the whole pipeline** — `type`, `valueGetter`, `formatter` and `renderer` are all ignored when set. Return a `Twig\Markup` for raw HTML, or pair a plain-string return with `twigFilter: 'raw'` |
| `valueGetter` | `Closure\|null` | `null` | Stage-1 raw-value extractor `($data, int $index, $column)`. Unlike `value` it keeps the rest of the pipeline (`formatter`, the type's `render`, escaping), so it is the way to feed a `type` (e.g. `type: 'html'`) |
| `formatter` | `Closure\|null` | `null` | Stage-2 display formatter `($rawValue, $data, $column)`; overrides the type's `format` step |
| `renderer` | `Closure\|null` | `null` | Stage-3 cell renderer `($displayValue, $data, $column)`; overrides the type's `render` step. Return a `Twig\Markup` for raw HTML |
| `format` | `array` | `[]` | Per-column options passed to the data type's pipeline stages (e.g. `['decimals' => 2]` for `number`/`currency`) |
| `twigFilter` | `string\|null` | `null` | Any Twig filter applied to the rendered value (e.g. `raw`, `upper`, `date('d/m/Y')`) |
| `active` | `bool\|array\|Closure` | `true` | Whether the column is registered on the grid **at all**. An inactive (`false`) column is dropped before any wiring: no header, body cell, filter, export entry or CRUD form field — as if it were never declared. Use it for access control (deciding *who* may see a column). An **array** narrows this per context — `['inIndex' => bool, 'inShow' => bool, 'inCreate' => bool, 'inUpdate' => bool]`, omitted keys default to `true` — so a column can be dropped from just the grid, the detail view, or one of the CRUD forms (see [Per-context visibility](#per-context-visibility-onlyon--hideon)). Contrast with `visible`, which keeps the column but hides it. A closure is evaluated once at build time |
| `visible` | `bool\|Closure` | `true` | Whether a (registered) column is shown; `false` columns are still rendered in the DOM and data — just hidden with CSS and toggleable via the UI. To remove a column entirely, use `active` instead |
| `filter` | `array\|bool\|null` | `null` | Column filter definition (requires a `SearchModel`). `true` enables a filter whose type is inherited from the column `type`; an array may set its own `type` to override it. The optional `clear` key chooses the clear affordance(s) — funnel icon, inline ✕ or external chip (see [Clearing a single column's filter](04_filtering.md#clearing-a-single-columns-filter--filterclear)) |
| `sortable` | `bool` | `true` | Whether clicking the header sorts the grid |
| `filterable` | `bool` | `true` | Whether the column shows a filter input |
| `filterBar` | `bool` | `false` | Render this column's filter in the `{filterBar}` section instead of inline in the header row |
| `headerMirror` | `bool` | `false` | Only with `filterBar: true` (text/number filters): also render a synced "mirror" input in the column header. Off by default → the filter lives **only** in the filterBar |
| `priority` | `int` | `0` | [Responsive](05_layout.md#responsive-column-collapse) collapse priority (needs the `responsive` grid option). `0` pins the column; a higher number collapses *first* on narrow screens |

### `active` vs `visible` — access control

`visible: false` still ships the column (DOM + data); it is only hidden with CSS
and can be re-enabled from the UI. `active: false` removes it entirely — it is
never registered, so it has no header, no cell, no filter, no export column and
no field in the generated CRUD form. That makes `active` the right switch for
**per-user / per-role column access**:

```php
protected function buildColumns(): array
{
    $canSeeSalary = $this->isGranted('ROLE_HR');

    return [
        ['attribute' => 'name'],
        [
            'attribute' => 'salary',
            'type'      => 'money',
            'active'    => $canSeeSalary,        // absent for everyone else
            'control'   => ['type' => 'money'],
        ],
        // a closure is also accepted (evaluated once at build time):
        ['attribute' => 'ssn', 'active' => fn() => $this->isGranted('ROLE_ADMIN')],
    ];
}
```

Because inactive columns never reach the CRUD form, a user who cannot see a
column also cannot edit its value through the grid's add/update form.

### Per-context visibility (`onlyOn*` / `hideOn*`)

The same `active` switch drives **where** a column appears across the four
contexts the bundle renders: `index` (the grid table), `show` (the detail view),
`create` and `update` (the CRUD forms). Instead of writing the `active` array by
hand, the fluent builders expose one shortcut per case — the equivalent of
EasyAdmin's `onlyOnIndex()` / `onlyOnDetail()` / `onlyOnForms()`, but named after
this bundle's own contexts and with a per-form pair EasyAdmin doesn't have
(`create` vs `update`):

| Method | Column appears in |
|--------|-------------------|
| `onlyOnIndex()` | the grid table only |
| `onlyOnShow()` | the detail view only |
| `onlyOnForm()` | both CRUD forms (create + update) |
| `onlyOnCreate()` | the create form only |
| `onlyOnUpdate()` | the update (edit) form only |
| `hideOnIndex()` | everywhere except the grid table |
| `hideOnShow()` | everywhere except the detail view |
| `hideOnForm()` | everywhere except the CRUD forms |
| `hideOnCreate()` | everywhere except the create form |
| `hideOnUpdate()` | everywhere except the update form |

This is the right tool for fields you don't want in the grid but do want in the
form — long text, a slug, an image upload — without falling back to
`visible(false)` (which keeps the field in the DOM and data, just hidden). A blog
post that shows a rich-text editor in the form and the rendered HTML on the
detail page:

```php
use Fedale\GridviewBundle\Column\Config\HtmlColumn;
use Fedale\GridviewBundle\Column\Config\MediaColumn;
use Fedale\GridviewBundle\Column\Config\RichTextColumn;
use Fedale\GridviewBundle\Column\Config\TextColumn;

protected function buildColumns(): array
{
    return [
        TextColumn::new('title')->label('Title')->sortable()->required(),

        // Editor in the create/update form; rendered HTML on the detail page.
        RichTextColumn::new('content')->label('Content')->onlyOnForm(),
        HtmlColumn::new('content')->label('Content')->onlyOnShow(),

        // Slug and upload belong in the forms, never in the grid.
        TextColumn::new('slug')->label('Slug')->onlyOnForm(),
        MediaColumn::new('featuredImage')->label('Image')->onlyOnForm(),

        // A read-only counter that makes sense only on the detail page.
        NumberColumn::new('viewCount')->label('Views')->onlyOnShow(),
    ];
}
```

Two columns can share the same `attribute` (as `content` does above): one active
in the form, the other on the detail page. `onlyOnForm()`/`hideOnForm()` cover
both create and update at once; reach for `onlyOnCreate()`/`onlyOnUpdate()` (or
the finer `control.modes` key) only when a field must differ between adding and
editing.

### Per-view visibility (`onlyInViews` / `hideInViews`)

`active.inIndex` is all-or-nothing across the data renderers: a column in the
index is drawn by the table, the card view and the list view alike. That rarely
suits all three at once — a table can carry twelve columns comfortably, while a
card with twelve label/value pairs is unreadable.

The `views` axis scopes a column to named renderers, and `hideInViews` expresses
the complement:

| Method | Column appears in |
|--------|-------------------|
| `onlyInViews('card')` | the card view only |
| `onlyInViews('table', 'list')` | the table and the list, not the card view |
| `hideInViews('card')` | every view except the card one |
| `hideInViews('card', 'list')` | the table only (with the three built-in renderers) |

```php
use Fedale\GridviewBundle\Column\Config\DateColumn;
use Fedale\GridviewBundle\Column\Config\TextColumn;

protected function buildColumns(): array
{
    return [
        // Drawn by every renderer (the default).
        TextColumn::new('name')->label('Name')->sortable(),

        // A long teaser: reads well in a card, wrecks a table row.
        TextColumn::new('summary')->label('Summary')->onlyInViews('card'),

        // Housekeeping metadata: fine in a dense table, noise on a card.
        DateColumn::new('createdAt')->label('Created')->hideInViews('card', 'list'),
    ];
}
```

The names are renderer keys — `table`, `card`, `list`, `board`, or any custom strategy you
mapped in `display.renderer.map` (see
[Choosing the data renderer](05_layout.md#choosing-the-data-renderer)). A name
listed in both wins as a *hide*.

**What the axis does and does not touch.** A column excluded from the active view
renders nothing there — no header, no cell, no entry in the "Columns" toggle — but
it stays a registered column, exactly like `hideOnIndex()`:

- its **filter** is still built and still applied, and its filter chip still shows
  in a view that hides the column (otherwise an applied filter would become
  impossible to clear);
- its **CRUD control** and detail-view cell are untouched — those are contexts,
  not views;
- it is **not exported from a view that hides it**: the export link reports the
  columns on screen, so a card-only column lands in the CSV of the card view and
  stays out of the table's (see [The file matches the
  screen](10_export.md#the-file-matches-the-screen)).

Two things stay out of scope by design. The per-view choice is the developer's,
not the user's: the "Columns" dropdown is a table-only affordance and continues to
list what the table draws. And a custom card/list item template gets the filtering
for free **only** if it iterates `gridview.indexColumns` — that property resolves
to the columns of the view being rendered.

## Virtual columns — one to read, several to write

A grid often wants a field that does not exist. A full name, built from a first
and a last name. An address, joined from street, city and zip. Rendering it is a
closure away, but the CRUD form then needs the real fields back — so the same
thing gets declared twice, in two places, and drifts apart over time.

`VirtualColumn` declares both at once. It renders the joined value, and each of
its `from()` sources becomes a column of its own, hidden behind it and carrying
the control that writes the underlying field:

```php
use Fedale\GridviewBundle\Column\Config\VirtualColumn;

protected function buildColumns(): array
{
    return [
        VirtualColumn::new('fullName')->label('Name')->from(['firstName', 'lastName']),
    ];
}
```

| Context | What it renders |
|---------|-----------------|
| the grid | one `Name` column: `Ada Lovelace` |
| the detail view | the same single column |
| create / update | two fields: `firstName` and `lastName` |

A bare attribute name gets a default text control. Pass a builder instead when the
source needs more — its own label, a type, validation:

```php
VirtualColumn::new('fullName')->label('Name')->from([
    TextColumn::new('firstName')->label('First name')->required(),
    TextColumn::new('lastName')->label('Last name')->required(),
]),

// Any separator, and dot notation to reach into a relation
VirtualColumn::new('place')->label('Place')->from(['city', 'country.name'], separator: ', '),
```

Parts that are empty are dropped rather than padded, so a missing middle name
leaves no double space behind. An explicit `value()`/`valueGetter()` on the column
wins over the join, and a source that declares its own `active` keeps it — pass
`['attribute' => 'lastName', 'active' => ['inIndex' => true]]` to put a source
back on screen next to the virtual column.

**Sorting and searching stay the grid's business.** The joined value exists only
at render time, so there is nothing for the database to order or match. Both are
one config entry away, because each takes several fields per key:

```php
// dataConfig(): sort by last name, then first name, under the virtual column's key
'sort' => ['map' => [
    'fullName' => ['asc' => ['e.lastName', 'e.firstName'], 'desc' => ['e.lastName', 'e.firstName']],
]],

// …and search across both at once
'options' => ['behavior' => ['globalSearch' => ['e.firstName', 'e.lastName']]],
```

**What it is not.** A virtual column has no field behind it, so it cannot be
inline-edited, and its sources are hidden from the grid — which means the export
carries the joined `Name` rather than the two parts (see [The file matches the
screen](10_export.md#the-file-matches-the-screen)). The whole mechanism is
authoring-time: by the time the grid renders, these are ordinary columns.

## Column types

The root `type` of a column has **two flavours**:

1. **Data types** — describe the *kind of data* the column holds. They render via
   `DataColumn` and, crucially, set the **default filter type** (see
   [Inheriting the filter type from the column](04_filtering.md#inheriting-the-filter-type-from-the-column)).
   When `type` is omitted it defaults to **`text`**.
2. **Structural types** — dedicated column classes for non-data concerns (selection,
   numbering, actions).

```php
$columns = [
    ['type' => 'checkbox'],                       // structural: row selection
    ['type' => 'serial'],                         // structural: row numbers
    ['attribute' => 'email'],                     // data: text (the default)
    ['attribute' => 'active', 'type' => 'boolean'], // data: renders ✓/✗
    ['type' => 'action'],                         // structural: action links
];
```

**Data types** (rendered by `DataColumn`):

| Type | Renders as | Default filter |
|------|-----------|----------------|
| `text` | Raw scalar / closure value, Twig-escaped (**default** when `type` is omitted) | `text` |
| `html` | Trusted HTML rendered raw (wrapped in `Twig\Markup`) — the explicit "raw" path, alternative to `twigFilter: 'raw'` | — (none) |
| `richText` | Same as `html` (alias `richtext`) | — (none) |
| `uuid` | Raw value | `text` |
| `json` | Raw value | `text` |
| `boolean` | `✓` / `✗` for truthy / falsy values | `boolean` |
| `number` | Raw value | `number` |
| `money` | Number formatted as a currency **amount** (see `format` options), in one currency or each row's own; write-side twin is the `money` control | `number` |
| `currency` | The ISO currency **code** itself (EUR, USD, …), optionally with its localized name (see `format` options); write-side twin is the `currency` control — distinct from `money`, mirroring Symfony's/EasyAdmin's own split | `text` |
| `percent` | Number formatted as a percentage | `number` |
| `rating` | Numeric rating | `number` |
| `date` | Raw value (format it with `twigFilter`) | `date` |
| `datetime` | Raw value | `date` |
| `time` | Raw value, time only (no date) | `date` |
| `link` | `<a>` link | `text` |
| `url` | `<a>` link to the value | `text` |
| `email` | `mailto:` link | `text` |
| `tel` | `tel:` link | `text` |
| `select` | Raw value mapped through choices (alias `choice`) | `choice` |
| `multiSelect` | Multiple selected choices | `choice` |
| `badge` | Value rendered as a styled badge | `text` |
| `list` | Array rendered as a list | `text` |
| `relation` | Raw value (use `value`/`valueGetter` to render the related label) | `relation` |
| `media` | Inline `<img>` for images, otherwise a download link (see [The `media` type](#the-media-type--file-uploads)) | — (none) |
| `color` | A colour swatch next to the raw hex value | `text` |
| `country` | ISO country code rendered with a flag + localized name (see `format` options) | `text` |
| `language` | ISO language code rendered with its localized name | `text` |
| `locale` | Locale code rendered with its localized display name | `text` |
| `timezone` | IANA timezone id with its current UTC offset (see `format` options) | `text` |
| `fullName` | First, middle and last name in one cell (see [Composite types](#composite-types--one-value-from-several-fields)) | — (none) |
| `address` | A postal address from its parts, on one line or several | — (none) |
| `phone` | A `tel:` link from a number and its calling code | — (none) |
| `hidden` | Raw value, passthrough — its purpose is auto-wiring the `hidden` control; combine with `visible: false` | — (none) |
| `data` | Raw value (legacy alias of `text`) | `text` |

**Structural types** (dedicated classes):

| Type | Class | Description |
|------|-------|-------------|
| `checkbox` | `CheckboxColumn` | Row selection with header toggle; not sortable or filterable |
| `serial` | `SerialColumn` | Auto-incrementing row index |
| `action` | `ActionColumn` | View / update / delete action links |

> A `value` closure always wins over the data type's built-in rendering — set
> `type: 'boolean'` for the ✓/✗ default, or supply your own `value` to override it.

## Composite types — one value from several fields

Some values are stored in parts: a name in first and last name, an address in
street, city and postal code, a price in an amount and a currency code. The
`fullName`, `address` and `phone` types put the parts back together in one cell,
and `money` learns to read each row's currency.

Map each part to the row field it comes from with `format.fields`. Dot notation
reaches into a relation or an embedded object:

```php
use Fedale\GridviewBundle\Column\Config\AddressColumn;
use Fedale\GridviewBundle\Column\Config\FullNameColumn;
use Fedale\GridviewBundle\Column\Config\MoneyColumn;
use Fedale\GridviewBundle\Column\Config\PhoneColumn;

protected function buildColumns(): array
{
    return [
        // "Ada Lovelace", or "Lovelace, Ada" with ->lastFirst()
        FullNameColumn::new('name')->label('Name')
            ->fields(first: 'firstName', last: 'lastName'),

        // "Via Appia Nuova 12, 00183 Roma, Italy"
        AddressColumn::new('address')->label('Address')
            ->fields(street1: 'street', city: 'city', postalCode: 'zip', country: 'country.code'),

        // <a href="tel:+442079460958">+44 20 7946 0958</a>
        PhoneColumn::new('phone')->fields(callingCode: 'phonePrefix'),

        // "$1,250.00" on a USD row, "€9.90" on a EUR row
        MoneyColumn::new('price')->currencyField('currencyCode'),
    ];
}
```

The same columns as arrays:

```php
['attribute' => 'name', 'type' => 'fullName', 'format' => [
    'fields' => ['first' => 'firstName', 'last' => 'lastName'],
    'order'  => 'lastFirst',
]],
['attribute' => 'price', 'type' => 'money', 'format' => [
    'currency' => 'EUR',                          // the fallback for a row with no code
    'fields'   => ['currency' => 'currencyCode'],
]],
```

| Type | Parts | Falls back to the attribute | Options |
|------|-------|-----------------------------|---------|
| `fullName` | `first`, `middle`, `last` | — | `order`: `firstLast` (default) or `lastFirst` |
| `address` | `street1`, `street2`, `city`, `state`, `postalCode`, `country` | — | `lines`, `multiline`, `separator`, `countryName`, `locale` |
| `phone` | `number`, `callingCode`, `countryCode` | `number` | `showCountry` |
| `money` | `amount`, `currency` | `amount` | the usual `currency`, `decimals`, `locale` |

The part in the third column is read from the column's attribute when `fields`
doesn't map it, so a phone column on `phone` maps only its calling code, and a
money column on `price` maps only its currency. A part name that the type doesn't
know throws an exception listing the ones it does.

**Without `fields`**, the parts are read by name from the attribute's own value
when that value is an array: a Doctrine embeddable or a JSON field shaped like
`{"first": "Ada", "last": "Lovelace"}` needs no mapping. When the attribute holds
a plain string, it's shown as it is.

**Parts that are empty are dropped**, so a missing middle name or second street
line leaves no gap or dangling comma.

### Address lines

Address layouts differ by country, so `lines` is a list of templates, one per
line, with a `{part}` token for each part. A line left empty once its parts are
filled in is dropped. The default suits most of Europe:

```php
// default: ['{street1}', '{street2}', '{postalCode} {city}', '{state}', '{country}']

// A US layout, one line per line of the cell
AddressColumn::new('address')
    ->fields(street1: 'street', city: 'city', state: 'state', postalCode: 'zip')
    ->lines(['{street1}', '{city}, {state} {postalCode}'])
    ->multiline(),
```

On a single line the lines are joined with `separator` (default `, `). A
two-letter `country` is shown as its localized name when `symfony/intl` is
installed; set `countryName: false` to keep the code.

### Phone numbers

`phone` writes the number in international form, `+44 20 7946 0958`, and links
it to `tel:+442079460958`. A leading national zero is dropped after the calling
code, except for Italy and San Marino, where it's part of the number
(`+39 06 1234567`). A row with a country code but no calling code shows the
number followed by the country, `0612345678 (FR)`, because mapping one code to
the other needs a numbering-plan library; turn that off with `showCountry: false`.
A number stored in one field, prefix included, is a plain `tel` column.

### What composite types don't do

They're display types. The parts live in separate fields, so:

- **No control.** `control: true` would edit the attribute alone. To write the
  parts in the CRUD form, use a [virtual column](#virtual-columns--one-to-read-several-to-write)
  instead (it joins plain text, without the type's formatting), or declare the
  parts as columns of their own that only appear in the form.
- **No default filter.** Search the parts with `globalSearch`, or put a filter on
  a column of the field you want to match.
- **Sorting** works on the attribute when the attribute is a real field (a
  `fullName` column on `lastName` sorts by surname). Otherwise, map the column's
  key to the fields in `dataConfig()['sort']['map']`, as for a virtual column.
- **No footer total** on a `money` column that maps its currency: an amount in
  dollars and one in euros don't add up, so leave the sum off that column.

## Footer summaries

Any column can render a **summary cell** in the table footer through the `footer`
key. On a numeric column this is typically an aggregate — a total, an average,
the minimum or maximum — and on a structural column (for example `checkbox`) it
can be a plain label placed next to the numbers.

```php
$columns = [
    ['type' => 'checkbox', 'footer' => 'Total'],
    ['attribute' => 'name'],
    ['attribute' => 'qty',   'type' => 'number',   'footer' => 'sum'],
    ['attribute' => 'price', 'type' => 'currency', 'footer' => ['agg' => 'avg']],
];
```

The aggregate value is formatted through the column's own `type`, so a `currency`
total looks like the body cells (symbol, decimals, thousands separator).

### Aggregate functions

Pass an aggregate name as a string, or a `FooterAggregate` case:

| Name | Aggregates |
|------|------------|
| `sum` | Total of the column values |
| `avg` | Average |
| `min` | Smallest value |
| `max` | Largest value |
| `count` | Number of rows (rendered as a plain integer) |
| `countDistinct` | Number of distinct values |

### Scope — filtered dataset vs current page

By default an aggregate is computed over the **whole filtered dataset**, not just
the rows on the current page — one extra aggregate query, so `sum` on a paginated
grid is the total of every matching row. Set the scope to `page` to reduce over
the current page's rows only (no extra query):

```php
['attribute' => 'qty', 'type' => 'number', 'footer' => ['agg' => 'sum', 'scope' => 'page']],
```

Dataset scope needs a data provider that can aggregate (the Doctrine
`EntityDataProvider` does) and a plain scalar attribute on the query root. An
aggregate over a relation path (`order.qty`) or an unsupported provider falls
back to page scope automatically.

### Raw expressions

For a computed aggregate, give a raw DQL `expr` — it runs in the dataset query:

```php
['attribute' => 'total', 'type' => 'currency',
 'footer' => ['expr' => 'SUM(e.qty * e.price)', 'scope' => 'dataset']],
```

The `e` alias is the query root. Raw expressions and `sum` over joined,
row-multiplying relations can be inflated by the join; use `scope: 'page'` or a
tailored `expr` when that matters.

### Literal label or custom cell

A string that is not an aggregate name is rendered as a **literal label** — this
is how you write "Total" (or "SOMMA") in the footer cell of the `checkbox`
column. For full control, pass a closure `($datasetValue, $rows, $column)` that
returns a string or `Twig\Markup`:

```php
['attribute' => 'status',
 'footer' => fn ($value, $rows, $column) => new \Twig\Markup(
     sprintf('<strong>%d</strong> rows', count($rows)),
     'UTF-8',
 )],
```

Footer cells are rendered only when at least one column declares a `footer`;
otherwise the footer keeps its default "N results" line.

## The `media` type — file uploads

The `media` type handles **binary files** (images, PDFs, SVGs, …). It has two sides:

- **Read (grid):** the column value is a **URL/path** to the file. When the value looks
  like an image it renders an inline `<img class="gv-img">`, otherwise an `<a class="gv-file" download>`
  link. The decision is by extension/mime in `display: 'auto'` mode and can be forced.
- **Write (create/update form):** a `media` **control** renders a file-upload button
  (a Symfony `FileType`). The control is **unmapped** — it is *not* tied to an entity
  property. The bundle handles *phase 1* (receiving and validating the upload); your
  app handles *phase 2* (storing the bytes and populating the entity) through an
  **`upload` callable** in the control spec. This keeps the bundle storage-agnostic:
  use the local filesystem, S3/Flysystem, or anything else.

```php
[
    'attribute' => 'filename',          // also the upload field name (unmapped)
    'label'     => 'File',
    'type'      => 'media',
    // Read side: build the public URL the grid links to / shows.
    'value'     => fn (array $d) => $d['filename'] ? '/uploads/'.$d['path'].'/'.$d['filename'] : null,
    // Write side: the upload button + your phase-2 storage callback.
    'control' => [
        'type'     => 'media',
        'required' => true,
        'modes'    => ['create'],       // optional: only show the upload on create
        'upload'   => function (UploadedFile $file, object $entity): void {
            // Read size/mime BEFORE move(): the temp file is gone afterwards.
            $size = (int) $file->getSize();
            $name = uniqid('', true).'-'.$file->getClientOriginalName();
            $file->move($projectDir.'/public/uploads/asset', $name);

            $entity->setPath('uploads/asset');
            $entity->setFilename($name);
            $entity->setSize($size);
            $entity->setType($file->getClientMimeType());
        },
    ],
]
```

The `upload` callable receives `(UploadedFile $file, object $entity, FormInterface $form)`
and runs on `POST_SUBMIT` only when a file was actually uploaded (so editing other fields
without re-uploading leaves the file untouched). Add a `File`/`Image` constraint via
`control.constraints` to validate size/mime in phase 1.

### Showing the current file

The bare `media` control is only an upload input: on an edit form it doesn't show what's stored.
Give it `current` and it draws the file the record holds, with a link, its size, a preview for an
image, "Remove" when the field isn't required, and the input replacing it. Gridview doesn't store
files, so you describe the stored one with a `MediaFile` (id, name, size in bytes, download URL,
thumbnail URL):

```php
use Fedale\GridviewBundle\Form\Control\MediaFile;

'control' => [
    'type'    => 'media',
    'accept'  => 'application/pdf',
    'current' => $asset->hasFile()
        ? new MediaFile((string) $asset->getId(), $asset->getFilename(), $asset->getSize(), '/uploads/'.$asset->getFilename())
        : null,   // null: nothing stored yet, the control still binds as below
],
```

With `current` (even `null`), the control is **mapped** and binds:

| The user… | Data |
|---|---|
| leaves it alone | the current file's id |
| uploads a file | the `UploadedFile` |
| ticks "Remove" | `null` |

With `'multiple' => true` and `current` a list of `MediaFile`, it draws the files in their order,
each with buttons to move it up or down and to remove it (the `gridview-media-list` controller),
and an input adding files at the end. It binds a list: the ids kept, in the order the user left
them, then an `UploadedFile` per new file. Only ids from `current` are taken back from the browser,
so a form can't attach somebody else's file. The `upload` callable, when given, receives each new
`UploadedFile` as before.

**Display options** (passed via the column's `format`):

| Option | Default | Description |
|--------|---------|-------------|
| `display` | `'auto'` | `'auto'` decides by extension/mime; `'image'` always `<img>`; `'download'` always a link |
| `mimeType` | `null` | Explicit mime used by `'auto'` when the URL has no telling extension |
| `imageExtensions` | `jpg,jpeg,png,gif,svg,webp,avif` | Extensions treated as images in `'auto'` mode |
| `alt`, `width`, `height`, `fallback` | — | Image rendering (`fallback` shown when the value is empty) |
| `downloadLabel` | basename of the URL | Link text for non-image files |

> The `media` type has **no filter** (`inferFilterType()` returns `null`). It supersedes
> the former `image` type.

## ActionColumn — token-based actions

`ActionColumn` renders per-row action buttons (show, edit, delete, or anything custom).
Which buttons appear is controlled by a **layout string** of `{token}` placeholders — the same
concept used for the grid layout system.

### Default behaviour

```php
['type' => 'action']
```

What it renders depends on the controller:

- **Under `AbstractCrudGridController`** the column is **auto-wired**: a bare
  `['type' => 'action']` (no explicit `buttons`) gets working `{show} {edit} {delete}`
  triggers pointing at the convention CRUD routes — no hand-written closures. Each
  token maps to a route (`show`, `edit`→`update`, `clone`, `delete`) and is only
  emitted if that route actually exists, so missing routes render nothing instead of
  dead links. See [Default action buttons (auto-wired)](#default-action-buttons-auto-wired).
- **Under the read-only `AbstractGridController`** (or a standalone `ActionColumn` with
  no `buttons`) the cell renders **empty** — declare `buttons` to populate it.

> Out of the box `{show}` needs a `show` route with the same prefix (e.g. an
> `AbstractDetailController`); a plain `AbstractCrudGridController` has no such route, so
> `{show}` stays empty until you add one. Set `actionLayout => '{edit} {delete}'` if you
> don't use a detail view.

### Default action buttons (auto-wired)

A CRUD controller fills a bare `action` column's `buttons` for you, using the same
`CrudButton` helpers you'd write by hand (the auto-wiring is skipped entirely the moment
you declare your own `buttons`). The token layout comes from `actionLayout`:

```php
// viewConfig() — PHP override (wins over YAML)
protected function viewConfig(): array
{
    return ['actionLayout' => '{edit} {delete}'];   // drop {show} if there's no show route
}
```

```yaml
# config/packages/gridview.yaml — per-grid override
fedale_gridview:
    gridviews:
        customer:
            options:
                actionLayout: '{edit} {clone} {delete}'
```

Resolution order: `viewConfig()['actionLayout']` → YAML `gridviews.<id>.options.actionLayout`
→ built-in `'{show} {edit} {delete}'`. You can also keep the auto buttons but reorder/limit
them per column with a `layout` on the spec (`['type' => 'action', 'layout' => '{edit}']`) —
the spec `layout` wins over `actionLayout`.

### Controlling which buttons appear

Set `layout` to any combination of built-in or custom token names:

```php
['type' => 'action', 'layout' => '{show}']

['type' => 'action', 'layout' => '{edit} {delete}']

['type' => 'action', 'layout' => '{show} {archive} {delete}']
```

### Custom button content

The `buttons` key maps token names to their rendering specification.
You can mix `ActionButton` objects, closures, plain HTML strings, or arrays:

```php
use Fedale\GridviewBundle\Column\ActionButton;

$columns = [
    [
        'type'    => 'action',
        'layout'  => '{show} {edit} {delete}',
        'buttons' => [
            // Closure — full control, receives the row data and row index
            'show' => new ActionButton(
                fn(array $row, int $i) => sprintf(
                    '<a href="/customers/%d" class="btn btn-sm btn-outline-primary">View</a>',
                    $row['id']
                )
            ),

            // Plain HTML string — static content
            'edit' => new ActionButton(
                '<a href="#" class="btn btn-sm btn-outline-secondary">Edit</a>'
            ),

            // Array shorthand — no need to import ActionButton
            'delete' => [
                'content' => fn(array $row) => sprintf(
                    '<a href="/customers/%d/delete" class="btn btn-sm btn-danger">Delete</a>',
                    $row['id']
                ),
            ],
        ],
    ],
];
```

### Role-based visibility

Pass a `roles` array to hide a button from users who lack **all listed roles**.
Only one role needs to match (OR logic). Requires the Symfony Security component.

```php
use Fedale\GridviewBundle\Column\ActionButton;

'buttons' => [
    'show' => new ActionButton(
        fn(array $row) => '<a href="/customers/' . $row['id'] . '">View</a>',
    ),

    // Shown only to ROLE_EDITOR or ROLE_ADMIN
    'edit' => new ActionButton(
        fn(array $row) => '<a href="/customers/' . $row['id'] . '/edit">Edit</a>',
        roles: ['ROLE_EDITOR', 'ROLE_ADMIN'],
    ),

    // Shown only to ROLE_ADMIN
    'delete' => new ActionButton(
        fn(array $row) => '<a href="/customers/' . $row['id'] . '/delete">Delete</a>',
        roles: ['ROLE_ADMIN'],
    ),
],
```

When the security component is not installed, the `roles` check is skipped and all
buttons are shown regardless.

### Conditional visibility per row

Use the `visible` parameter (bool or closure) to show or hide a button based on row data:

```php
'edit' => new ActionButton(
    fn(array $row) => '<a href="/customers/' . $row['id'] . '/edit">Edit</a>',
    visible: fn(array $row, int $i) => $row['active'] === true,
),
```

### Array shorthand (no import needed)

All `ActionButton` constructor options are available as array keys:

```php
'buttons' => [
    'delete' => [
        'content' => fn(array $row) => '<a href="/customers/' . $row['id'] . '/delete">Delete</a>',
        'roles'   => ['ROLE_ADMIN'],
        'visible' => fn(array $row) => $row['deletable'] === true,
    ],
],
```

### Adding a completely custom action

Any token name works — just add a matching entry in `buttons`:

```php
[
    'type'    => 'action',
    'layout'  => '{show} {impersonate}',
    'buttons' => [
        'show'        => new ActionButton(fn($row) => '<a href="/customers/' . $row['id'] . '">View</a>'),
        'impersonate' => new ActionButton(
            fn($row) => '<a href="/?_switch_user=' . $row['email'] . '">Impersonate</a>',
            roles: ['ROLE_ALLOWED_TO_SWITCH'],
        ),
    ],
]
```

### Summary of `ActionButton` constructor

```php
new ActionButton(
    content: string|\Closure,   // HTML string or fn(mixed $row, int $index): string
    roles:   string[],          // Symfony roles required (empty = always shown)
    visible: bool|\Closure,     // fn(mixed $row, int $index): bool, or plain bool
)
```

### ActionColumn options reference

These keys are specific to `['type' => 'action']` and have no meaning for data columns
(`id`, `name`, `email`, …).

| Key | Type | Default | Description |
|-----|------|---------|-------------|
| `layout` | `string` | `'{show} {edit} {delete}'` | Token string controlling which buttons appear and in what order |
| `buttons` | `array` | built-in icon placeholders | Map of token name → `ActionButton`, callable, HTML string, or array spec |
| `label` | `string` | `'Actions'` | Column header text |

### YAML configuration

Column definitions — including `layout` and `buttons` — **cannot be set from YAML**.
The YAML config (`fedale_gridview` in `gridview.yaml`) only covers grid-level `options`
(layout tokens, globalSearch, useTurbo, …) and `attributes`.

Columns must always be declared in PHP because they routinely contain closures (for `value`,
`visible`, `buttons`), which YAML cannot represent.

---

## Registering custom column types

Third-party code can register new column types through `ColumnFactory::register()`.
The typical place is a Symfony `CompilerPass` or a bundle's `boot()` method:

```php
// src/MyBundle/DependencyInjection/RegisterColumnsPass.php
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;

class RegisterColumnsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $factory = $container->findDefinition('fedale_gridview.column_factory');
        $factory->addMethodCall('register', ['badge', BadgeColumn::class]);
    }
}
```

Or at runtime before calling `setColumns()`:

```php
$factory->register('badge', BadgeColumn::class);
```

`BadgeColumn` must implement `Fedale\GridviewBundle\Column\ColumnInterface`.

## Dot-notation for nested data

When the data row contains nested arrays (e.g. from a JOIN), use dot-notation in `attribute`:

```php
[
    'attribute' => 'profile.fullname',
    'label'     => 'Full Name',
],
```

Or use a `value` closure for full control:

```php
[
    'attribute' => 'profile_fullname',
    'label'     => 'Full Name',
    'value'     => function (array $data, int $index, ColumnInterface $column): string {
        return $data['profile']['firstname'] . ' ' . $data['profile']['lastname'];
    },
],
```

## Returning arrays from `value`

When `value` returns an array, combine it with a compound `twigFilter`:

```php
[
    'attribute'  => 'locations',
    'label'      => 'Locations',
    'value'      => function (array $data, int $index, ColumnInterface $column): array {
        return array_map(
            fn($loc) => '<a href="/location/' . $loc['id'] . '">' . $loc['zipcode'] . '</a>',
            $data['locations']
        );
    },
    'twigFilter' => "join(', ', ' and ')|raw",
],
```

## Rendering raw HTML

Body cells are printed **without** an automatic `|raw`, so Twig escapes the
output by default. There are three ways to emit trusted HTML, all equivalent in
output — pick by where you want the safety to live:

```php
// 1. value closure returning Twig\Markup — marks the string as already-safe
'value' => fn (array $data, int $index, ColumnInterface $column): Markup =>
    new Markup('<a href="mailto:' . $data['email'] . '">' . $data['email'] . '</a>', 'UTF-8'),

// 2. value closure returning a plain string + twigFilter: 'raw'
'value'      => fn (array $data): string => '<a href="mailto:' . $data['email'] . '">' . $data['email'] . '</a>',
'twigFilter' => 'raw',

// 3. valueGetter (plain string) + type: 'html' — the html type wraps it in Markup for you
'type'        => 'html',
'valueGetter' => fn (array $data): string => '<a href="mailto:' . $data['email'] . '">' . $data['email'] . '</a>',
```

Use `valueGetter` (option 3) rather than `value` whenever you want the `type` to
handle escaping — `value` short-circuits before the type runs, so `type: 'html'`
has no effect when paired with `value`.

### Cell templates with `renderTemplate()`

The closure receives the column as its **last argument**, and the column exposes
`renderTemplate($name, $context)` which renders a Twig template with the grid's
environment — handy for non-trivial cell markup:

```php
'type'        => 'html',
'valueGetter' => fn (array $data, int $index, ColumnInterface $column): string =>
    $column->renderTemplate('gridview/_posts_popularity.html.twig', [
        'count'     => (int) ($data['postCount'] ?? 0),
        'published' => (int) ($data['publishedCount'] ?? 0),
    ]),
```

---

[← Previous: Getting Started](01_getting-started.md) · [Documentation index](index.md) · [Next: Sorting & Pagination →](03_sorting-pagination.md)

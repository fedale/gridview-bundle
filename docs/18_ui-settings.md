# UI settings — let end users configure the grids

> ← Back to the [main documentation](index.md) · related: [Configuration](11_configuration.md), [JavaScript](12_javascript.md)

The UI settings modal lets the end user change grid options at runtime, without touching
code or YAML:

- **global** values apply to every grid;
- **per-grid** values override the global ones for a single grid.

The bundle offers one setting by default, the **default renderer** (table / cards / list, and the
board on the grids that have one), and ships [more of them](#built-in-settings) that you turn on. New
settings are one PHP class each (see [Adding a setting](#adding-a-setting)).

## Precedence

From lowest to highest:

1. bundle defaults and YAML (`defaults`, `gridviews.<id>`)
2. the controller's `viewConfig()`
3. the global UI setting
4. the per-grid UI setting
5. the values your code [pins](#values-that-win-over-the-users) on the grid
6. request-time choices, e.g. `?view=` from the view switcher

Only the option the setting targets is replaced (e.g. `display.renderer.default`); the rest
of the configuration, such as the renderer `map`, is untouched. A stored value a grid cannot
honour is skipped for that grid, and the next value in line applies. For example, a global
"cards" default does nothing on a grid whose `renderer.map` has no `card` entry.

In a multi-tenant app the values of the current tenant come first. Tenant 0 holds the
platform defaults, which apply only where the tenant has set nothing:

```
tenant's grid value → tenant's global value → platform grid value → platform global value
```

A tenant that sets "cards" for all grids therefore sees cards on every grid that supports
them, even where the platform set a per-grid default.

## Built-in settings

List the ones you want to offer, in the order of the form. The list replaces the default one
(`[renderer]`), so an upgrade of the bundle never adds a field to your modal:

```yaml
# config/packages/gridview.yaml
fedale_gridview:
    ui_settings: [page_size, page_sizes, renderer, show_export]
```

| Setting | Values | Option |
|---|---|---|
| `page_size` | 1 to 500 | `pagination.defaultPageSize`; raises `maxPageSize` when it's lower |
| `page_sizes` | up to 10 numbers, as `10, 25, 50` | `pagination.pageSizeOptions` |
| `pagination_mode` | `numeric`, `infinite` | `behavior.pagination.mode` |
| `page_select` | yes, no | `behavior.pagination.pageSelect` |
| `page_select_from` | 2 to 1000 | `behavior.pagination.pageSelectThreshold` |
| `renderer` | the renderers of the grid's `map` | `display.renderer.default` |
| `show_thead` | yes, no | `display.showThead` |
| `responsive` | yes, no | `behavior.responsive` (only columns with a `priority` fold) |
| `reorder_columns` | yes, no | `behavior.reorderColumns` |
| `filters_in_header` | yes, no | `behavior.filterControls.inHeader` |
| `filter_auto_bar` | `auto`, `on`, `off` | `behavior.filterControls.autoBar` (`null`, `true`, `false`) |
| `filter_inline_clear` | yes, no | `behavior.filterControls.inlineClear` |
| `filter_clear` | `header`, `input`, `chip`, `none` | `behavior.filterControls.clear`; `chip` adds `{filterChips}` to the header when the layout has none |
| `filter_choices_from` | 0 to 1000 | `behavior.filterControls.choiceControlsThreshold` |
| `show_title`, `show_search`, `show_saved_searches`, `show_columns_menu`, `show_export`, `show_summary`, `show_page_size` | yes, no | a token of `display.layout` |
| `use_turbo` | yes, no | `behavior.useTurbo` |
| `max_query_length` | 1000 to 8000 | `behavior.maxQueryLength` |

- The `show_*` settings take a token out of the layout, or leave the layout as you wrote it: "yes"
  doesn't add a token that isn't there. They hide a control, they don't forbid it. A grid without its
  export menu still answers at the export URL, so keep the access rules on the route.
- "No" is a value, not the absence of one: a grid set to "no" stays so when the global scope says "yes".

## Enabling it

The values are stored and resolved by
[fedale/setting-bundle](https://github.com/fedale/setting-bundle) (scoped settings), an
optional dependency. Without it, the modal's route answers 404 and grids render exactly as
configured in code. Install it (PHP 8.2+):

```bash
composer require fedale/setting-bundle
```

Then give its scoped settings a store, for example the built-in Doctrine table:

```php
// config/packages/fedale_setting.php
use Symfony\Config\FedaleSettingConfig;

return static function (FedaleSettingConfig $config): void {
    $config->scoped()->store('doctrine');
};
```

```yaml
# config/packages/fedale_setting.yaml
fedale_setting:
    scoped:
        store: doctrine
```

Generate the migration for its `setting_scoped` table with
`php bin/console make:migration`. The values live in the `gridview.ui` namespace, at the
scope levels `global` and `grid` (the scope id is the grid id). See the setting-bundle README
for custom stores and caching.

Import the route that serves the modal body:

```yaml
# config/routes/gridview_ui_settings.yaml
gridview_ui_settings:
    resource: '@FedaleGridviewBundle/src/Controller/UiSettingsController.php'
    type: attribute
    prefix: /gridview/_settings
```

Then place a trigger and the modal inside one element carrying the `gridview-ui-settings`
Stimulus controller. Typically this is the page header, so it works on every page:

```twig
<div data-controller="gridview-ui-settings"
     data-gridview-ui-settings-url-value="{{ path('fedale_gridview_ui_settings') }}"
     data-gridview-ui-settings-grid-value="{{ gridview.id|default('') }}">
    <button type="button" data-action="gridview-ui-settings#open">
        {{ 'ui_settings.menu'|trans({}, 'GridviewBundle') }}
    </button>

    {% include '@FedaleGridview/ui_settings/_modal.html.twig' %}
</div>
```

The `grid` value preselects the current page's grid; leave it empty for the global scope.

## How it works (Hotwire)

- The modal body is a `<turbo-frame id="gv-ui-settings">`, loaded when the modal opens.
- Switching the scope submits a GET form inside the frame; Turbo navigates only the frame.
- Saving POSTs the form and redirects back with `saved=1` (Post/Redirect/Get). When the
  "saved" marker arrives, the controller reloads every `turbo-frame[id^="gridview-"]` on the
  page from the current URL. The grids re-render with the new settings without a full page
  reload.
- When a grid has `useTurbo` off, there is no frame to reload: the page is reloaded instead.
- Grids are discovered automatically: every `AbstractGridController` service becomes a scope,
  described by `describeGrid()` from its `viewConfig()` alone. Grids built without a controller
  are declared by a provider, see [Grids built at runtime](#grids-built-at-runtime).

## Grids built at runtime

A grid you build with `GridviewBuilderFactory` — one per record type of a metadata-driven app, for
example — has no controller to describe it, so the modal doesn't know it: opening the modal on its
id answers 404. Declare those grids with a `GridDescriptorProviderInterface` service. It's
autoconfigured, so the class is all you write:

```php
// src/Grid/RecordGridDescriptors.php
namespace App\Grid;

use App\Metadata\ObjectRegistry;
use Fedale\GridviewBundle\Contract\GridDescriptorProviderInterface;
use Fedale\GridviewBundle\UiSettings\GridDescriptor;

final class RecordGridDescriptors implements GridDescriptorProviderInterface
{
    public function __construct(
        private readonly ObjectRegistry $objects,
        private readonly RecordGridOptions $gridOptions,
    ) {}

    public function getGridDescriptors(): iterable
    {
        foreach ($this->objects->all() as $object) {
            yield new GridDescriptor(
                'record_' . $object->name(),          // the id passed to setId()
                $object->pluralLabel(),               // the scope's name in the modal
                $this->gridOptions->for($object),     // what the grid gets from setOptions()
            );
        }
    }
}
```

The descriptor's options are a copy of the options the grid receives from `setOptions()`: the
modal reads them to know, for instance, which renderers the grid maps. Build both from one place —
here a `RecordGridOptions` service that the code building the grid uses too — so the copy can't
drift from the real grid.

The providers are only asked when the modal needs the list of scopes, never while a grid renders,
and at most once per request. A provider may depend on the request (the tenant, the user's
language): the registry is tagged `kernel.reset`, so a long-running worker (FrankenPHP's worker
mode) asks the providers again on the next request instead of listing the previous one's grids.
When two grids share an id they share one scope, and a controller's grid wins over a provider's.

## Grids that share their settings, or have none

A grid reads the settings of its own id. When several grids stand for the same thing (the views of
one record type, for example), give them one scope:

```php
$builder
    ->setId('record_pet__archive')
    ->setUiSettingsScope('record_pet');   // reads what is saved for "record_pet"
```

Describe that scope once to the modal, with a `GridDescriptor` whose id is `record_pet`.

A null scope opts the grid out, the global settings included. It suits a page such as a log, whose
layout isn't up to the users:

```php
$builder->setId('audit_log')->setUiSettingsScope(null);
```

## Values that win over the users'

The settings win over the options your code passes. When a grid is more specific than its scope, and
its own value must stay, pin it by setting key:

```php
$builder->setPinnedUiSettings(['page_size' => 100]);
```

- A pinned value follows the rules of a stored one: a value the grid can't honour gives way to it.
- A key that isn't a declared setting throws an `InvalidArgumentException`.
- Pins need setting-bundle, as every UI setting does. If your app may run without it, pass the value
  in the options too.

The user who changes a pinned option in the modal sees no effect. Tell them why with a hint, shown
under the field:

```php
new GridDescriptor('record_pet', 'Pets', $options, hints: [
    'page_size' => 'The view "All pets" sets its own.',   // already translated
]);
```

## Adding a setting

For an option that takes one value as it is, extend `BoolUiSetting`, `IntUiSetting` or
`ChoiceUiSetting`. Their label is the `ui_settings.<key>.label` translation key:

```php
use Fedale\GridviewBundle\UiSettings\IntUiSetting;

final class PageJumpUiSetting extends IntUiSetting
{
    public function __construct()
    {
        parent::__construct('page_jump_from', 'behavior.pagination.pageSelectThreshold', min: 2, max: 50);
    }
}
```

Extend `AbstractUiSetting` (or implement `UiSettingInterface`). It is a setting-bundle
scoped setting, so setting-bundle's autoconfiguration registers it, and the field appears in
the modal:

```php
use Fedale\GridviewBundle\UiSettings\AbstractUiSetting;
use Fedale\GridviewBundle\UiSettings\GridDescriptor;

final class EmptyTextUiSetting extends AbstractUiSetting
{
    public function key(): string        { return 'emptyText'; }
    public function optionPath(): string { return 'display.emptyText'; }
    public function label(): string      { return 'ui_settings.empty_text.label'; }

    public function choicesFor(?GridDescriptor $grid): array
    {
        return ['ui_settings.empty_text.short' => 'Nothing here', 'ui_settings.empty_text.long' => 'No records match your filters'];
    }
}
```

| Method | Purpose |
|---|---|
| `key()` | storage key, unique within the `gridview.ui` namespace |
| `optionPath()` | dotted path of the grid option it writes |
| `label()` / `help()` | `GridviewBundle` translation keys |
| `supportsGlobal()` / `supportsGrid($grid)` | which scopes offer the field |
| `choicesFor($grid)` | `label key => value`, narrowed per grid when needed |
| `isApplicable($value, $options)` | render-time guard against values a grid can't honour; `$options` is the grid's resolved options, or null outside a grid |

When one option isn't enough, implement `UiSettingApplierInterface` too: its
`apply(array $options, mixed $value): array` replaces the write at `optionPath()`. Besides the three
groups of options it receives `pagination`, the page sizes of the data provider.

`AbstractUiSetting` also answers setting-bundle's own questions from these: `namespace()`
is `gridview.ui`, `type()` is an enum, `supportsScope()` follows `supportsGlobal()`, and the
global choices are validated on save. Override `constraints()` to add Symfony Validator
constraints.

The modal renders every setting as an optional field: a select when `choicesFor()` returns choices,
else a number or a text input, after the setting's `type()`. An empty field means "inherit", and it
names the value inherited: from the global scope or the platform defaults, else the code
configuration.

`UiSettingsFormBuilder` builds that form. It's a service, so a settings page of your own can use it
with the values and the inherited values `UiSettingsResolver` gives.

---

[← Previous: Tutorial — Filter clear affordances: choose how to remove a filter](17_tutorial-filter-clear-affordances.md) · [Documentation index](index.md) · [Next: Form components →](19_form-components.md)

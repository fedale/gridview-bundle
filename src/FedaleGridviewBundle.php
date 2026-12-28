<?php

namespace Fedale\GridviewBundle;

use Fedale\GridviewBundle\Column\Type\ColumnTypeInterface;
use Fedale\GridviewBundle\Contract\DataProviderInterface;
use Fedale\GridviewBundle\Contract\GridDataSourceInterface;
use Fedale\GridviewBundle\Contract\GridDescriptorProviderInterface;
use Fedale\GridviewBundle\Contract\PaginatorStrategyInterface;
use Fedale\GridviewBundle\Controller\AbstractGridController;
use Fedale\GridviewBundle\Export\ExporterInterface;
use Fedale\GridviewBundle\UiSettings\BuiltInUiSettings;
use Fedale\GridviewBundle\UiSettings\UiSettingsResolver;
use Fedale\SettingBundle\FedaleSettingBundle;
use Fedale\SettingBundle\Scoped\ScopedSettingsResolver;
use Fedale\SettingBundle\Scoped\ScopedSettingsWriter;
use Fedale\SettingBundle\Scoped\SettingDefinitionInterface;
use Fedale\SettingBundle\Scoped\SettingDefinitionRegistry;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Gridview Bundle.
 */
class FedaleGridviewBundle extends AbstractBundle
{
    // protected string $extensionAlias = 'gridview';

    public function loadExtension(array $config, ContainerConfigurator $containerConfigurator, ContainerBuilder $containerBuilder): void
    {
        // Service definitions live in YAML: Symfony 8 dropped XML support from the
        // DependencyInjection component (no XmlFileLoader), and the AbstractBundle
        // configurator loader only handles PHP/YAML. YAML works on 6.4 through 8.x.
        $containerConfigurator->import('../config/services.yaml');
        $containerConfigurator->import('../config/columns.yaml');

        // Any service implementing ExporterInterface (incl. host-app ones) is
        // auto-tagged and collected by the export registry.
        $containerBuilder->registerForAutoconfiguration(ExporterInterface::class)
            ->addTag('fedale_gridview.exporter');

        // Likewise, any host-app ColumnTypeInterface service is auto-tagged and
        // collected by the column type registry (custom data types, zero config).
        $containerBuilder->registerForAutoconfiguration(ColumnTypeInterface::class)
            ->addTag('fedale_gridview.column_type');

        // Any PaginatorStrategyInterface service (incl. host-app ones) is auto-tagged
        // and collected by the paginator strategy registry, selectable via
        // `options.pagination.mode`. Reusing a built-in name overrides it.
        $containerBuilder->registerForAutoconfiguration(PaginatorStrategyInterface::class)
            ->addTag('fedale_gridview.paginator_strategy');

        // Any host-app DataProviderInterface service is auto-tagged and made
        // resolvable by service id via the tagged_locator injected into
        // GridviewBuilder/GridviewBuilderFactory (see config/services.yaml),
        // selectable per grid via `defaults.dataProvider`
        // / `gridviews.<id>.dataProvider` — no controller code required to swap a
        // grid's data source away from the default (Doctrine-backed) provider.
        $containerBuilder->registerForAutoconfiguration(DataProviderInterface::class)
            ->addTag('fedale_gridview.data_provider');

        // A grid names its `dataSource` by service id through this tag's
        // locator (see GridviewBuilder::useDataSource()).
        $containerBuilder->registerForAutoconfiguration(GridDataSourceInterface::class)
            ->addTag('fedale_gridview.data_source');

        // JsonDataProvider is a ready-made HTTP-backed provider, but it needs
        // symfony/http-client (an optional dependency, see composer.json
        // "suggest"). Guarded so an app without it never sees the service defined
        // at all — the container never references @http_client, so it can't fail
        // to compile. Selected per grid via `dataProvider:
        // Fedale\GridviewBundle\DataProvider\JsonDataProvider`; the endpoint,
        // response shape, headers (token) etc. come from the grid's
        // dataConfig()["model"], so a single shared instance serves every grid.
        if (class_exists(\Symfony\Component\HttpClient\HttpClient::class)) {
            $containerBuilder->register(\Fedale\GridviewBundle\DataProvider\JsonDataProvider::class, \Fedale\GridviewBundle\DataProvider\JsonDataProvider::class)
                ->setArgument('$httpClient', new \Symfony\Component\DependencyInjection\Reference('http_client'))
                ->setArgument('$eventDispatcher', new \Symfony\Component\DependencyInjection\Reference('event_dispatcher'))
                ->addMethodCall('setSort', [new \Symfony\Component\DependencyInjection\Reference('fedale_gridview.sort')])
                ->addMethodCall('setPagination', [new \Symfony\Component\DependencyInjection\Reference('fedale_gridview.pagination')])
                ->addMethodCall('setSearchModel', [new \Symfony\Component\DependencyInjection\Reference('fedale_gridview.search_model')])
                ->addTag('fedale_gridview.data_provider');
        }

        // make:gridview:crud is dev-tooling only, guarded so an app without
        // symfony/maker-bundle installed never sees the service defined at all.
        // DoctrineHelper is wired by its MakerBundle service id, not autowired by
        // class: MakerBundle's own service definition for it isn't autowireable.
        if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
            $containerBuilder->register(\Fedale\GridviewBundle\Maker\MakeGridCrud::class, \Fedale\GridviewBundle\Maker\MakeGridCrud::class)
                ->setArgument('$doctrineHelper', new \Symfony\Component\DependencyInjection\Reference('maker.doctrine_helper'))
                ->setArgument('$generator', new \Symfony\Component\DependencyInjection\Reference('maker.generator'))
                ->setArgument('$fileManager', new \Symfony\Component\DependencyInjection\Reference('maker.file_manager'))
                ->addTag('maker.command');
        }

        // Every grid controller becomes a per-grid scope of the UI settings modal.
        $containerBuilder->registerForAutoconfiguration(AbstractGridController::class)
            ->addTag('fedale_gridview.grid');

        // Grids a host builds at runtime have no controller: a provider of its
        // own describes them to the same modal.
        $containerBuilder->registerForAutoconfiguration(GridDescriptorProviderInterface::class)
            ->addTag('fedale_gridview.grid_descriptor_provider');

        // UI settings are fedale/setting-bundle scoped settings, an optional
        // dependency (see composer.json "suggest"): without the bundle installed
        // and enabled nothing is defined, grids render as configured in code and
        // the modal's route answers 404. Host UiSettingInterface services need no
        // tag of ours: setting-bundle autoconfigures every SettingDefinitionInterface.
        if (interface_exists(SettingDefinitionInterface::class) && self::isBundleEnabled($containerBuilder, FedaleSettingBundle::class)) {
            $containerBuilder->register('fedale_gridview.ui_settings.resolver', UiSettingsResolver::class)
                ->setArguments([
                    new Reference(ScopedSettingsResolver::class),
                    new Reference(ScopedSettingsWriter::class),
                    new Reference(SettingDefinitionRegistry::class),
                ]);
            $containerBuilder->setAlias(UiSettingsResolver::class, 'fedale_gridview.ui_settings.resolver');

            $settings = BuiltInUiSettings::all();
            foreach (array_unique($config['ui_settings']) as $key) {
                [$class, $arguments] = $settings[$key];
                $containerBuilder->register('fedale_gridview.ui_settings.' . $key, $class)
                    ->setArguments($arguments)
                    ->addTag('fedale_setting.definition');
            }
        }

        // Strict options: every grid's options are validated before the merge
        // and an InvalidGridOptionsException lists what would otherwise be
        // ignored without a trace. null (the default) follows kernel.debug, so
        // a mistake breaks the page in development and costs nothing in prod.
        $strict = $config['strict_options'] ?? ($containerBuilder->hasParameter('kernel.debug') && (bool) $containerBuilder->getParameter('kernel.debug'));
        if ($strict) {
            $containerBuilder->setAlias('fedale_gridview.strict_options_validator', 'fedale_gridview.options_validator');
        }

        // The gridview:* commands need symfony/console, which the bundle does not require.
        if (class_exists(\Symfony\Component\Console\Command\Command::class)) {
            $containerBuilder->register(\Fedale\GridviewBundle\Command\CapabilitiesCommand::class, \Fedale\GridviewBundle\Command\CapabilitiesCommand::class)
                ->setArgument('$capabilities', new Reference('fedale_gridview.capabilities'))
                ->addTag('console.command');
            $containerBuilder->register(\Fedale\GridviewBundle\Command\ConfigSchemaCommand::class, \Fedale\GridviewBundle\Command\ConfigSchemaCommand::class)
                ->addTag('console.command');
        }

        $containerConfigurator->parameters()
            ->set('fedale_gridview.config', $config)
            ->set('fedale_gridview.themes', $config['themes'] ?? []);
    }

    /**
     * Read from `kernel.bundles`: the container given to loadExtension() holds
     * only this bundle's extension, so hasExtension() can't see the others.
     */
    private static function isBundleEnabled(ContainerBuilder $containerBuilder, string $bundleClass): bool
    {
        if (!$containerBuilder->hasParameter('kernel.bundles')) {
            return false;
        }

        return \in_array($bundleClass, (array) $containerBuilder->getParameter('kernel.bundles'), true);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
            ->scalarNode('template')->defaultValue('fedale')->end()
            // Global framework theme: maps the grid's presentational class
            // keys to a framework's real classes. 'default' keeps the
            // agnostic gv-* look. Built-ins: bootstrap5, tailwind. Custom
            // themes are declared under `themes` below. Per-gridview override
            // via `gridviews.<id>.options.theme`.
            ->scalarNode('theme')->defaultValue('default')->end()
            // Validate every grid's options and throw on unknown keys, wrong
            // types and unknown themes/renderers/paginators/layout tokens.
            // null follows kernel.debug (on in dev and test, off in prod).
            ->booleanNode('strict_options')->defaultNull()->end()
            // The bundle's own UI settings the host offers to its users, in the
            // order of the form. A list replaces the default, so it names the
            // renderer too when that one is wanted.
            ->arrayNode('ui_settings')
            ->info('Built-in options the users may set from the UI settings (needs fedale/setting-bundle).')
            ->enumPrototype()->values(array_keys(BuiltInUiSettings::all()))->end()
            ->defaultValue(BuiltInUiSettings::DEFAULTS)
            ->end()
            // Host-declared custom themes: map class keys (e.g. 'btn.primary')
            // to concrete CSS classes. `extends` starts from a built-in theme
            // and overrides only some keys; omitted keys fall back to default.
            ->arrayNode('themes')
            ->info('Custom framework themes (class key => CSS classes), declared by the host app.')
            ->useAttributeAsKey('name')
            ->arrayPrototype()
            ->children()
            ->scalarNode('extends')->defaultNull()->end()
            ->arrayNode('classes')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            // Instant client-side i18n. The full catalog (all locales) is
            // shipped to the browser; a headless JS runtime swaps text with
            // zero server roundtrip. Any external language switcher can drive
            // it (DOM event / global API / <html lang> observation).
            ->arrayNode('i18n')
            ->addDefaultsIfNotSet()
            ->info('Instant client-side translation of the grid chrome and column labels.')
            ->children()
            // Locales to ship to the browser (full catalog each).
            ->arrayNode('locales')
            ->scalarPrototype()->end()
            ->defaultValue(['en'])
            ->end()
            ->scalarNode('default')->defaultValue('en')->end()
            // Translation domain for app/tenant column labels & captions.
            ->scalarNode('client_domain')->defaultValue('Gridview')->end()
            // DOM event an external switcher dispatches to set the locale
            // (null disables the listener). detail[external_event_key] = locale.
            ->scalarNode('external_event')->defaultValue('gridview:set-locale')->end()
            ->scalarNode('external_event_key')->defaultValue('locale')->end()
            // Mirror the grid locale onto <html lang> changes (zero host code).
            ->booleanNode('observe_html_lang')->defaultTrue()->end()
            // Render the bundle's own switcher only when the page has none.
            ->booleanNode('lang_switcher')->defaultFalse()->end()
            // Persist (localStorage + cookie) on external-switcher changes too.
            ->booleanNode('persist_external')->defaultTrue()->end()
            ->scalarNode('cookie_name')->defaultValue('gv_locale')->end()
            ->end()
            ->end()
            ->arrayNode('defaults')
            ->addDefaultsIfNotSet()
            ->children()
            // Service id of a custom DataProviderInterface implementation used
            // for every grid; null keeps the bundle's default
            // (fedale_gridview.entity_data_provider, Doctrine-backed). The
            // service must implement DataProviderInterface — autoconfigured
            // host-app services get the required tag automatically, see
            // FedaleGridviewBundle::loadExtension(). Per-grid
            // `gridviews.<id>.dataProvider` overrides this.
            ->scalarNode('dataProvider')->defaultNull()->end()
            // `options:` is dissolved into three siblings, grouped by topic —
            // display (look & text), behavior (interaction), integration
            // (routes/CRUD wiring) — purely for readability; there is no
            // semantic significance to the split beyond that.
            ->arrayNode('display')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('caption')->defaultNull()->end()
            ->scalarNode('title')->defaultNull()->end()
            ->arrayNode('renderer')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('default')->defaultValue('table')->end()
            ->arrayNode('map')
            ->useAttributeAsKey('name')
            ->variablePrototype()->end()
            ->defaultValue([])
            ->end()
            ->end()
            ->end()
            ->scalarNode('emptyText')->defaultValue('No records found')->end()
            ->booleanNode('showThead')->defaultTrue()->end()
            ->booleanNode('showTfoot')->defaultTrue()->end()
            ->scalarNode('addLabel')->defaultValue('Add')->end()
            // Full-page CRUD wrapper template; ex `crud.pageTemplate`, now
            // bridged from `viewConfig()['template']['page']` — see
            // AbstractCrudGridController::crudOptions().
            ->scalarNode('crudTemplate')->defaultNull()->end()
            ->arrayNode('layout')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('shell')->defaultNull()->end()
            ->scalarNode('header')->defaultNull()->end()
            ->scalarNode('toolbar')->defaultNull()->end()
            ->scalarNode('dataview')->defaultNull()->end()
            ->scalarNode('footer')->defaultNull()->end()
            ->scalarNode('tfoot')->defaultNull()->end()
            ->arrayNode('templates')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->arrayNode('slots')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            // Per-region HTML attributes (region name => attr map).
            // Generalizes the fixed attributes.row/container/header/filter
            // bag; any region (shell, header, thead, …) can carry attrs.
            ->arrayNode('attrs')
            ->normalizeKeys(false)
            ->arrayPrototype()
            ->normalizeKeys(false)
            ->variablePrototype()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('behavior')
            ->addDefaultsIfNotSet()
            ->children()
            ->booleanNode('useTurbo')->defaultTrue()->end()
            ->arrayNode('globalSearch')
            ->scalarPrototype()->end()
            ->defaultValue([])
            ->end()
            ->scalarNode('formName')->defaultValue('fedaleForm')->end()
            ->integerNode('maxQueryLength')->defaultValue(4000)->end()
            // 'modal' | 'page' | 'custom'; ex `form.mode`, now bridged from
            // `viewConfig()['form']['mode']` — see
            // AbstractCrudGridController::crudOptions().
            ->scalarNode('crudMode')->defaultValue('modal')->end()
            // Symfony form theme(s) for the CRUD form: a template name or a list
            // of them. null → the bundle's gv_form_theme. Bridged from
            // `viewConfig()['form']['theme']` — see AbstractCrudGridController.
            ->variableNode('formTheme')->defaultNull()->end()
            ->arrayNode('filterControls')
            ->addDefaultsIfNotSet()
            ->children()
            ->booleanNode('inHeader')->defaultTrue()->end()
            ->booleanNode('inlineClear')->defaultFalse()->end()
            ->variableNode('clear')->defaultNull()->end()
            // Filter-bar auto-population; null = derived from the active
            // renderer (see Gridview::$options).
            ->variableNode('autoBar')->defaultNull()->end()
            ->integerNode('choiceControlsThreshold')->defaultValue(20)->end()
            ->end()
            ->end()
            ->arrayNode('pagination')
            ->addDefaultsIfNotSet()
            ->children()
            // Paginator strategy key (registry name). 'numeric' is the
            // built-in; host apps can register/override others.
            ->scalarNode('mode')->defaultValue('numeric')->end()
            ->booleanNode('pageSelect')->defaultTrue()->end()
            ->integerNode('pageSelectThreshold')->defaultValue(10)->end()
            // Strategy-specific extras (e.g. infiniteRootMargin).
            ->variableNode('options')->end()
            ->end()
            ->end()
            ->arrayNode('realtime')
            ->addDefaultsIfNotSet()
            ->info('Real-time grid updates over Mercure (signal + auto-refresh).')
            ->children()
            ->booleanNode('enabled')->defaultFalse()->end()
            ->scalarNode('topicPrefix')->defaultValue('gridview/')->end()
            ->end()
            ->end()
            ->booleanNode('reorderColumns')->defaultFalse()->end()
            ->booleanNode('responsive')->defaultFalse()->end()
            // Shows the {restrictionNotice} banner when the list is filtered
            // by permissions; a string overrides the default message.
            ->variableNode('restriction')->defaultFalse()->end()
            ->end()
            ->end()
            ->arrayNode('integration')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('addRoute')->defaultNull()->end()
            ->end()
            ->end()
            // DataProvider-level pagination — page size and its selectable
            // options. Distinct from `behavior.pagination` above, which is the
            // paginator UI (mode/pageSelect); these feed Pagination::setAttributes()
            // and default to that class's own hardcoded fallbacks (20/[]/50), so
            // leaving this section unset changes nothing. A controller's own
            // dataConfig()['pagination'] still wins over this bundle-wide default.
            ->arrayNode('pagination')
            ->addDefaultsIfNotSet()
            ->children()
            ->integerNode('defaultPageSize')->defaultValue(20)->end()
            ->arrayNode('pageSizeOptions')->integerPrototype()->end()->defaultValue([])->end()
            ->integerNode('maxPageSize')->defaultValue(50)->end()
            ->end()
            ->end()
            ->arrayNode('attributes')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('class')->defaultNull()->end()
            ->arrayNode('row')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('container')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('header')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('filter')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->end()
            ->end()
            // Defaults for ALL detail views. Sibling of the grid
            // options/attributes above; keys are detail-only (no
            // pagination/realtime/table layout), so permissive
            // variableNode bags keep it future-proof.
            ->arrayNode('detailview')
            ->addDefaultsIfNotSet()
            ->children()
            ->arrayNode('options')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('attributes')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('gridviews')
            ->useAttributeAsKey('name')
            ->arrayPrototype()
            ->children()
            // Overrides `defaults.dataProvider` for this grid only.
            ->scalarNode('dataProvider')->end()
            ->arrayNode('display')
            ->children()
            ->scalarNode('caption')->end()
            ->scalarNode('title')->end()
            // Per-grid override only accepts the scalar shorthand (active
            // strategy name) — the full {default, map} shape lives in
            // `defaults.display.renderer` only.
            ->scalarNode('renderer')->end()
            ->scalarNode('theme')->end()
            ->scalarNode('emptyText')->end()
            ->booleanNode('showThead')->end()
            ->booleanNode('showTfoot')->end()
            ->scalarNode('addLabel')->end()
            ->scalarNode('crudTemplate')->end()
            ->arrayNode('layout')
            ->children()
            ->scalarNode('shell')->end()
            ->scalarNode('header')->end()
            ->scalarNode('toolbar')->end()
            ->scalarNode('dataview')->end()
            ->scalarNode('footer')->end()
            ->scalarNode('tfoot')->end()
            ->arrayNode('templates')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->arrayNode('slots')
            ->normalizeKeys(false)
            ->scalarPrototype()->end()
            ->end()
            ->arrayNode('attrs')
            ->normalizeKeys(false)
            ->arrayPrototype()
            ->normalizeKeys(false)
            ->variablePrototype()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('behavior')
            ->children()
            ->booleanNode('useTurbo')->end()
            ->arrayNode('globalSearch')
            ->scalarPrototype()->end()
            ->end()
            ->scalarNode('formName')->end()
            ->integerNode('maxQueryLength')->end()
            ->scalarNode('crudMode')->end()
            ->arrayNode('filterControls')
            ->children()
            ->booleanNode('inHeader')->end()
            ->booleanNode('inlineClear')->end()
            ->variableNode('clear')->end()
            ->variableNode('autoBar')->end()
            ->integerNode('choiceControlsThreshold')->end()
            ->end()
            ->end()
            ->arrayNode('pagination')
            ->children()
            ->scalarNode('mode')->end()
            ->booleanNode('pageSelect')->end()
            ->integerNode('pageSelectThreshold')->end()
            ->variableNode('options')->end()
            ->end()
            ->end()
            ->arrayNode('realtime')
            ->children()
            ->booleanNode('enabled')->end()
            ->scalarNode('topicPrefix')->end()
            ->end()
            ->end()
            ->booleanNode('reorderColumns')->end()
            ->booleanNode('responsive')->end()
            ->variableNode('restriction')->end()
            ->end()
            ->end()
            ->arrayNode('integration')
            ->children()
            ->scalarNode('addRoute')->end()
            ->end()
            ->end()
            // Per-grid override of the DataProvider-level pagination defaults
            // (see `defaults.pagination` above). A controller's own
            // dataConfig()['pagination'] still takes final precedence.
            ->arrayNode('pagination')
            ->children()
            ->integerNode('defaultPageSize')->end()
            ->arrayNode('pageSizeOptions')->integerPrototype()->end()->end()
            ->integerNode('maxPageSize')->end()
            ->end()
            ->end()
            ->arrayNode('attributes')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('class')->defaultNull()->end()
            ->arrayNode('row')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('container')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('header')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('filter')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            // Per-id detail-view overrides. Sibling of `gridviews`: grid
            // and detail of the same entity SHARE the id (entity short name,
            // lowercased) but live in separate sections — no semantic clash.
            ->arrayNode('detailviews')
            ->useAttributeAsKey('name')
            ->arrayPrototype()
            ->children()
            ->arrayNode('options')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->arrayNode('attributes')->normalizeKeys(false)->variablePrototype()->end()->end()
            ->end()
            ->end()
            ->end()
            ->end()
        ;
    }

    //     public function build(ContainerBuilder $container): void
    //   {
    //       $container->addCompilerPass($this);
    //       //$container->addCompilerPass(new RegisterServiceSubscribersPass());
    //   }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}

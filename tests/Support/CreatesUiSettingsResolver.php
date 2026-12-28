<?php

namespace Fedale\GridviewBundle\Tests\Support;

use Fedale\GridviewBundle\UiSettings\BuiltInUiSettings;
use Fedale\GridviewBundle\UiSettings\UiSettingInterface;
use Fedale\GridviewBundle\UiSettings\UiSettingsResolver;
use Fedale\SettingBundle\Contract\TenantProviderInterface;
use Fedale\SettingBundle\Scoped\ScopedSettingsResolver;
use Fedale\SettingBundle\Scoped\ScopedSettingsWriter;
use Fedale\SettingBundle\Scoped\SettingDefinitionRegistry;
use Fedale\SettingBundle\Scoped\Store\ScopedStoreInterface;
use Symfony\Component\Validator\Validation;

trait CreatesUiSettingsResolver
{
    /**
     * @param array<int, array<string, array<string, string>>> $bags tenant => scope => key => stored value
     * @param list<string>                                     $keys the built-in settings offered
     */
    private function resolver(array $bags, int $tenantId = 0, ?ScopedStoreInterface $store = null, array $keys = BuiltInUiSettings::DEFAULTS): UiSettingsResolver
    {
        $store ??= new InMemoryScopedStore($bags);
        $definitions = new SettingDefinitionRegistry(array_map(self::setting(...), $keys));
        $tenant = new class($tenantId) implements TenantProviderInterface {
            public function __construct(private readonly int $tenantId)
            {
            }

            public function getCurrentTenantId(): int
            {
                return $this->tenantId;
            }
        };
        $core = new ScopedSettingsResolver($definitions, $store, $tenant);

        return new UiSettingsResolver(
            $core,
            new ScopedSettingsWriter($definitions, $store, $tenant, $core, Validation::createValidator()),
            $definitions,
        );
    }

    private static function setting(string $key): UiSettingInterface
    {
        [$class, $arguments] = BuiltInUiSettings::all()[$key];

        return new $class(...$arguments);
    }
}

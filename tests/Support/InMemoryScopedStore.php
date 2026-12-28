<?php

namespace Fedale\GridviewBundle\Tests\Support;

use Fedale\SettingBundle\Scoped\Scope;
use Fedale\SettingBundle\Scoped\ScopeChain;
use Fedale\SettingBundle\Scoped\Store\ScopedStoreInterface;

/**
 * Scoped store of a single namespace, in memory.
 */
final class InMemoryScopedStore implements ScopedStoreInterface
{
    /** @param array<int, array<string, array<string, string>>> $bags tenant => scope => key => stored value */
    public function __construct(public array $bags)
    {
    }

    public function load(string $namespace, ScopeChain $chain, array $tenantIds): array
    {
        $result = [];
        foreach ($tenantIds as $tenantId) {
            foreach ($chain->scopes as $scope) {
                $result[$tenantId][(string) $scope] = $this->bags[$tenantId][(string) $scope] ?? [];
            }
        }

        return $result;
    }

    public function save(string $namespace, Scope $scope, int $tenantId, array $values): void
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($this->bags[$tenantId][(string) $scope][$key]);
            } else {
                $this->bags[$tenantId][(string) $scope][$key] = $value;
            }
        }
    }
}

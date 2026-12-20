<?php

declare(strict_types=1);

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\PosModuleContract;

class ModuleRegistry
{
    /** @var array<string, PosModuleContract> */
    private array $modules = [];

    public function register(PosModuleContract $module): self
    {
        $this->modules[$module->key()] = $module;
        $module->register();

        return $this;
    }

    /** @return array<string, PosModuleContract> */
    public function all(): array
    {
        return $this->modules;
    }

    public function get(string $key): ?PosModuleContract
    {
        return $this->modules[$key] ?? null;
    }

    public function permissions(): array
    {
        $permissions = [];
        foreach ($this->modules as $module) {
            foreach ($module->permissions() as $permission) {
                $permissions[] = $permission;
            }
        }

        return $permissions;
    }

    public function features(): array
    {
        $features = [];
        foreach ($this->modules as $module) {
            foreach ($module->features() as $feature) {
                $features[$feature['key']] = $feature;
            }
        }

        return $features;
    }
}

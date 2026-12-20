<?php

declare(strict_types=1);

namespace App\Modules\Core\Contracts;

interface PosModuleContract
{
    public function key(): string;

    public function name(): string;

    /**
     * Hierarchical permission definitions for this module.
     *
     * @return array<int, array{code: string, name: string, parent?: string|null, node_type: string, description?: string|null, constraint_schema?: array|null}>
     */
    public function permissions(): array;

    /**
     * Toggleable feature definitions exposed by this module.
     *
     * @return array<int, array{key: string, name: string, module: string, description: string, default_simple: bool, default_full: bool}>
     */
    public function features(): array;

    public function register(): void;
}

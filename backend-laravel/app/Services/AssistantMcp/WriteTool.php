<?php

namespace App\Services\AssistantMcp;

use App\Models\User;

interface WriteTool
{
    public function name(): string;

    public function scope(): string;

    public function description(): string;

    public function schema(): array;

    public function destructive(): bool;

    /** Check the existing panel permission and whether the operation supports this store boundary. */
    public function availableFor(User $user, ?int $storeId): bool;

    /** Validate the arguments and enforce the store boundary on the affected records. */
    public function execute(array $arguments, User $user, ?int $storeId): array;
}

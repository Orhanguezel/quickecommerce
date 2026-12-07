<?php

namespace App\Services\AssistantMcp;

use App\Models\User;
use Illuminate\Support\Facades\Log;

final class WriteTools
{
    public function scopes(?User $owner = null, ?int $storeId = null): array
    {
        $scopes = [];
        foreach ($this->registered() as $tool) {
            if ($owner === null || $tool->availableFor($owner, $storeId)) {
                $scopes[] = $tool->scope();
            }
        }

        return array_values(array_unique($scopes));
    }

    public function list(array $connection): array
    {
        $tools = [];
        foreach ($this->forConnection($connection) as $name => $tool) {
            $security = [['type' => 'oauth2', 'scopes' => [$tool->scope()]]];
            $tools[] = [
                'name' => $name, 'description' => $tool->description(), 'inputSchema' => $tool->schema(),
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => $tool->destructive(), 'openWorldHint' => true],
                'securitySchemes' => $security, '_meta' => ['securitySchemes' => $security],
            ];
        }

        return $tools;
    }

    public function call(string $name, array $arguments, array $connection): ?array
    {
        if (! str_starts_with($name, 'yaz_')) {
            return null;
        }

        $owner = Access::connectionOwner($connection);
        if (! $owner) {
            return null;
        }
        $tool = $this->forConnection($connection, $owner)[$name] ?? null;
        if (! $tool) {
            return null;
        }

        Log::notice('Sportoonline MCP write invoked', [
            'connection_id' => $connection['id'], 'user_id' => $owner->id,
            'store_id' => $connection['store_id'], 'tool' => $name,
        ]);

        return $tool->execute($arguments, $owner, $connection['store_id']);
    }

    private function registered(): array
    {
        $tools = [];
        $enabled = config('assistant_mcp.writes_enabled', false);
        $exceptions = config('assistant_mcp.independent_write_tools', []);
        foreach (app()->tagged(WriteTool::class) as $tool) {
            if ($tool instanceof WriteTool && ($enabled || in_array($tool->name(), $exceptions, true))
                && strstr($tool->scope(), ':') === ':write'
                && isset(Access::SCOPES[strstr($tool->scope(), ':', true).':read'])) {
                $tools['yaz_'.$tool->name()] = $tool;
            }
        }

        return $tools;
    }

    private function forConnection(array $connection, ?User $owner = null): array
    {
        $tools = array_filter($this->registered(), fn (WriteTool $tool) => in_array($tool->scope(), $connection['scopes'], true));
        if ($tools === []) {
            return [];
        }

        $owner ??= Access::connectionOwner($connection);
        if (! $owner || $owner->activity_scope !== 'system_level' || ! $owner->status || $owner->deactivated_at) {
            return [];
        }

        return array_filter($tools, fn (WriteTool $tool) => $tool->availableFor($owner, $connection['store_id']));
    }
}

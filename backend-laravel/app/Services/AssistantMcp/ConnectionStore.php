<?php

namespace App\Services\AssistantMcp;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class ConnectionStore
{
    private const EMPTY_STATE = ['requests' => [], 'codes' => [], 'access' => [], 'refresh' => [], 'connections' => []];

    public static function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function read(callable $operation): mixed
    {
        return $this->access($operation, false);
    }

    public function write(callable $operation): mixed
    {
        return $this->access($operation, true);
    }

    private function access(callable $operation, bool $write): mixed
    {
        $directory = config('assistant_mcp.storage');
        File::ensureDirectoryExists($directory, 0700, true);
        $lock = fopen($directory.'/state.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('MCP connection storage is unavailable.');
        }

        try {
            if (! flock($lock, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException('MCP connection storage could not be locked.');
            }

            $path = $directory.'/state.json';
            $state = is_file($path)
                ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR)
                : self::EMPTY_STATE;
            if ($write) {
                foreach (array_keys(self::EMPTY_STATE) as $group) {
                    $state[$group] = array_filter($state[$group], fn (array $record) =>
                        ($record['retain_until'] ?? $record['expires_at']) > now()->timestamp);
                }
            }

            $result = $operation($state);
            if ($write) {
                $this->persist($directory, $path, json_encode($state, JSON_THROW_ON_ERROR));
            }

            return $result;
        } finally {
            fclose($lock);
        }
    }

    private function persist(string $directory, string $path, string $body): void
    {
        $temporary = tempnam($directory, '.state-');
        if ($temporary === false) {
            throw new RuntimeException('MCP connection storage is full or unavailable.');
        }

        try {
            if (file_put_contents($temporary, $body) !== strlen($body) || ! rename($temporary, $path)) {
                throw new RuntimeException('MCP connection changes could not be saved.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}

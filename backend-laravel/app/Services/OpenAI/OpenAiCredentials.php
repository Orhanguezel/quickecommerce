<?php

namespace App\Services\OpenAI;

use Illuminate\Support\Facades\Crypt;

final class OpenAiCredentials
{
    private const OPTION = 'com_openai_api_key';
    private const ENCRYPTED_MARKER = 'encrypted:';

    public function key(): string
    {
        $value = trim((string) com_option_get(self::OPTION));

        if (str_starts_with($value, self::ENCRYPTED_MARKER)) {
            return Crypt::decryptString(substr($value, strlen(self::ENCRYPTED_MARKER)));
        }

        return $value;
    }

    public function sharedOpenAiKey(): string
    {
        $key = $this->key();

        return str_starts_with($key, 'sk-') && !str_starts_with($key, 'sk-admin-') ? $key : '';
    }

    public function save(string $key): void
    {
        com_option_update(self::OPTION, self::ENCRYPTED_MARKER . Crypt::encryptString(trim($key)));
    }
}

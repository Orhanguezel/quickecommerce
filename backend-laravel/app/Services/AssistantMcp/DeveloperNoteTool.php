<?php

namespace App\Services\AssistantMcp;

use App\Models\User;
use App\Services\GrowthJournal\Journal;
use Illuminate\Support\Facades\Validator;

final class DeveloperNoteTool implements WriteTool
{
    public const NAME = 'buyume_yazilimci_notu';

    public function __construct(private Journal $journal) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function scope(): string
    {
        return 'growth:write';
    }

    public function description(): string
    {
        return 'Sportoonline Büyüme Günlüğü’nde Yazılımcı kuyruğuna açık görev ekler ve notu Hikâye’ye kaydeder. Görev ve hikâye kimliklerini döndürür.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'baslik' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 240],
                'not' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5000],
                'termin' => ['type' => 'string', 'format' => 'date'],
            ],
            'required' => ['baslik', 'not'],
            'additionalProperties' => false,
        ];
    }

    public function destructive(): bool
    {
        return false;
    }

    public function availableFor(User $user, ?int $storeId): bool
    {
        return $storeId === null && $user->hasRole('Super Admin')
            && (int) $user->id === config('assistant_mcp.growth_note_author_id');
    }

    public function execute(array $arguments, User $user, ?int $storeId): array
    {
        $rules = [
            'baslik' => ['required', 'string', 'min:2', 'max:240'],
            'not' => ['required', 'string', 'max:5000'],
            'termin' => ['sometimes', 'date_format:Y-m-d'],
        ];
        $input = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $arguments);
        $validator = Validator::make($input, $rules);
        if ($validator->fails() || array_diff_key($input, $rules)) {
            return CatalogTools::inputError('Bir başlık ve not girin. Termin varsa YYYY-AA-GG biçiminde olmalıdır.');
        }

        $data = $validator->validated();
        $result = $this->journal->developerNote($user, $data['baslik'], $data['not'], $data['termin'] ?? null);

        return CatalogTools::result([
            'gorev_id' => $result['id'], 'hikaye_id' => $result['storyId'], 'olusturuldu' => $result['created'],
        ]);
    }
}

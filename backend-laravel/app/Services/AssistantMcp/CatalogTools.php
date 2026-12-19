<?php

namespace App\Services\AssistantMcp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CatalogTools
{
    private const TOOLS = [
        'urunleri_listele' => ['catalog:read', 'Ürün kataloğunu mağaza, ad ve yayın durumuyla listeler.'],
        'stok_sorgula' => ['stock:read', 'Ürün numarası veya SKU ile stok durumunu listeler.'],
        'siparis_durum_ozeti' => ['orders:read', 'Son günlerdeki alt siparişleri durum ve ödeme durumuna göre sayar.'],
    ];

    public function __construct(private AdminData $admin) {}

    public function list(array $scopes, array $areas = []): array
    {
        $tools = [];
        foreach (self::TOOLS as $name => [$scope, $description]) {
            if (! in_array($scope, $scopes, true)) {
                continue;
            }

            $properties = match ($name) {
                'urunleri_listele' => ['arama' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 80], 'limit' => $this->limit()],
                'stok_sorgula' => ['urun_id' => ['type' => 'integer', 'minimum' => 1], 'sku' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100], 'limit' => $this->limit()],
                default => ['gun' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'default' => 7]],
            };
            $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
            if ($name === 'stok_sorgula') {
                $schema['anyOf'] = [['required' => ['urun_id']], ['required' => ['sku']]];
            }

            $tools[] = self::definition($name, $description, $scope, $schema);
        }

        return [...$tools, ...$this->admin->tools($areas)];
    }

    public static function definition(string $name, string $description, string $scope, array $schema): array
    {
        $security = [['type' => 'oauth2', 'scopes' => [$scope]]];

        return [
            'name' => $name, 'description' => $description, 'inputSchema' => $schema,
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false],
            'securitySchemes' => $security, '_meta' => ['securitySchemes' => $security],
        ];
    }

    public function call(string $name, array $arguments, array $connection): ?array
    {
        if (! isset(self::TOOLS[$name])) {
            return $this->admin->call($name, $arguments, $connection);
        }
        if (! in_array(self::TOOLS[$name][0], $connection['scopes'], true)) {
            return null;
        }
        $limit = 'sometimes|integer|min:1|max:30';
        $rules = match ($name) {
            'urunleri_listele' => ['arama' => 'sometimes|string|min:2|max:80', 'limit' => $limit],
            'stok_sorgula' => ['urun_id' => 'required_without:sku|integer|min:1', 'sku' => 'required_without:urun_id|string|max:100', 'limit' => $limit],
            default => ['gun' => 'sometimes|integer|min:1|max:30'],
        };
        $validation = Validator::make($arguments, $rules);
        if ($validation->fails() || array_diff_key($arguments, $rules)) {
            return self::inputError('Parametreleri araç tanımına göre girin.');
        }
        $args = $validation->validated();
        $store = $connection['store_id'];
        $result = ['magaza_id' => $store] + match ($name) {
            'urunleri_listele' => $this->products($store, $args),
            'stok_sorgula' => $this->stock($store, $args),
            default => $this->orders($store, $args),
        };

        return self::result($result);
    }

    public static function inputError(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }

    public static function result(array $result): array
    {
        return [
            'content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]],
            'structuredContent' => $result,
        ];
    }

    private function limit(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'default' => 10];
    }

    private function products(?int $store, array $args): array
    {
        $query = DB::table('products as p')->leftJoin('stores as s', 's.id', '=', 'p.store_id')
            ->whereNull('p.deleted_at')->when($store, fn ($q) => $q->where('p.store_id', $store));
        if (isset($args['arama'])) {
            $search = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($args['arama']));
            $query->whereRaw("p.name LIKE ? ESCAPE '!'", ['%'.$search.'%']);
        }

        return ['urunler' => $query->latest('p.id')->limit($args['limit'] ?? 10)->get(['p.id', 'p.store_id', 'p.name', 'p.slug', 'p.status', 's.name as magaza'])];
    }

    private function stock(?int $store, array $args): array
    {
        $query = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')
            ->when($store, fn ($q) => $q->where('p.store_id', $store))
            ->when(isset($args['urun_id']), fn ($q) => $q->where('v.product_id', $args['urun_id']))
            ->when(isset($args['sku']), fn ($q) => $q->where('v.sku', $args['sku']));

        return ['varyantlar' => $query->orderBy('v.id')->limit($args['limit'] ?? 10)
            ->get(['v.id', 'v.product_id', 'p.store_id', 'p.name', 'v.sku', 'v.stock_quantity', 'v.status'])];
    }

    private function orders(?int $store, array $args): array
    {
        $days = (int) ($args['gun'] ?? 7);
        $since = now()->subDays($days);

        return [
            'gun' => $days, 'baslangic' => $since->toIso8601String(),
            'ozet' => DB::table('orders')->where('created_at', '>=', $since)
                ->when($store, fn ($q) => $q->where('store_id', $store))
                ->select('status', 'payment_status')->selectRaw('count(*) as siparis_adedi')
                ->groupBy('status', 'payment_status')->orderBy('status')->orderBy('payment_status')->get(),
        ];
    }
}

<?php

namespace App\Services\GrowthJournal;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Access
{
    public const PERMISSION = '/admin/buyume';

    public const ACTIONS = ['view', 'insert', 'update', 'delete'];

    public static function for(?User $user): array
    {
        $denied = array_fill_keys(self::ACTIONS, false);
        if (! $user || $user->activity_scope !== 'system_level' || ! $user->status || $user->deactivated_at) {
            return $denied;
        }
        if ($user->hasRole('Super Admin')) {
            return array_fill_keys(self::ACTIONS, true);
        }

        $grants = DB::table('role_has_permissions as grants')
            ->join('permissions as p', 'p.id', '=', 'grants.permission_id')
            ->whereIn('grants.role_id', $user->roles->modelKeys())
            ->where('p.name', self::PERMISSION)->where('p.guard_name', 'api')->where('p.available_for', 'system_level')
            ->where('grants.view', true)
            ->get(array_map(fn ($action) => "grants.{$action}", self::ACTIONS));

        return array_map(fn ($action) => $grants->contains(fn ($grant) => (bool) $grant->{$action}), array_combine(self::ACTIONS, self::ACTIONS));
    }
}

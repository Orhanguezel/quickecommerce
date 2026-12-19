<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('setting_options')->where('option_name', 'theme_one')->first();
        if (! $row || empty($row->option_value)) {
            return;
        }

        $theme = json_decode((string) $row->option_value, true);
        if (! is_array($theme)) {
            return;
        }

        $changed = false;

        if (isset($theme['theme_style'][0]['colors'][0]) && is_array($theme['theme_style'][0]['colors'][0])) {
            $colors = &$theme['theme_style'][0]['colors'][0];
            if (strtoupper((string) ($colors['primary'] ?? '')) === '#22C55E') {
                $colors['primary'] = '#15803D';
                $changed = true;
            }
            if (strtoupper((string) ($colors['secondary'] ?? '')) === '#16A34A') {
                $colors['secondary'] = '#14532D';
                $changed = true;
            }
        }

        if (isset($theme['theme_header'][0]) && is_array($theme['theme_header'][0])) {
            $header = &$theme['theme_header'][0];
            if (strtoupper((string) ($header['row1_bg'] ?? '')) === '#15803D') {
                $header['row1_bg'] = '#14532D';
                $changed = true;
            }
            if (strtoupper((string) ($header['row3_button_bg'] ?? '')) === '#22C55E') {
                $header['row3_button_bg'] = '#15803D';
                $changed = true;
            }
        }

        if ($changed) {
            DB::table('setting_options')
                ->where('id', $row->id)
                ->update([
                    'option_value' => json_encode($theme, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: preserve theme palette customizations.
    }
};

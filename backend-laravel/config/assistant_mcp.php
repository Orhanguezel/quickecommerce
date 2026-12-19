<?php

return [
    'enabled' => (bool) env('ASSISTANT_MCP_ENABLED', false),
    'writes_enabled' => (bool) env('ASSISTANT_MCP_WRITES_ENABLED', false),
    'growth_note_author_id' => (int) env('ASSISTANT_MCP_GROWTH_NOTE_AUTHOR_ID', 0),
    'independent_write_tools' => (int) env('ASSISTANT_MCP_GROWTH_NOTE_AUTHOR_ID', 0) > 0
        ? [\App\Services\AssistantMcp\DeveloperNoteTool::NAME] : [],
    'issuer' => rtrim((string) env('ASSISTANT_MCP_ISSUER', 'https://sportoonline.com'), '/'),
    'panel' => rtrim((string) env('ASSISTANT_MCP_PANEL', 'https://panel.sportoonline.com'), '/'),
    'storage' => env('ASSISTANT_MCP_STORAGE', storage_path('app/assistant-mcp')),
];

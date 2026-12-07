<?php

return [
    'enabled' => (bool) env('ASSISTANT_MCP_ENABLED', false),
    'writes_enabled' => (bool) env('ASSISTANT_MCP_WRITES_ENABLED', false),
    'issuer' => rtrim((string) env('ASSISTANT_MCP_ISSUER', 'https://sportoonline.com'), '/'),
    'panel' => rtrim((string) env('ASSISTANT_MCP_PANEL', 'https://panel.sportoonline.com'), '/'),
    'storage' => env('ASSISTANT_MCP_STORAGE', storage_path('app/assistant-mcp')),
];

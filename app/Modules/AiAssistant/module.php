<?php

return [
    'name' => 'AiAssistant',
    'label' => 'AI Assistant',
    'group' => 'PENGATURAN',
    'icon' => 'cog',
    'order' => 95,
    'menu' => [
        ['label' => 'AI Assistant', 'route' => 'ai-assistant.chat.view', 'permission' => 'ai-assistant.chat'],
        ['label' => 'Pengaturan Persona', 'route' => 'ai-assistant.settings', 'permission' => 'ai-assistant.settings'],
    ],
    'permissions' => [
        'ai-assistant' => [
            'label' => 'AI Assistant',
            'actions' => ['chat', 'settings'],
        ],
    ],
];

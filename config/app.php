<?php
return [
    'name' => '初源CHAT',
    'base_path' => dirname(__DIR__),
    'storage_path' => dirname(__DIR__) . '/storage',
    'upload_path' => dirname(__DIR__) . '/uploads',
    'database' => [
        'driver' => 'sqlite',
        'sqlite_path' => dirname(__DIR__) . '/storage/database.sqlite',
        'mysql' => [
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'chuyuanchat',
            'username' => 'root',
            'password' => '',
            'charset' => 'utf8mb4',
        ],
    ],
    'security' => [
        'token_ttl' => 60 * 60 * 24 * 30,
        'max_upload_size' => 10 * 1024 * 1024,
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'txt'],
    ],
    'defaults' => [
        'admin_username' => 'admin',
        'admin_password' => 'admin123456',
        'checkin_reward' => 10,
        'continuous_bonus' => 5,
        'new_user_reward' => 50,
    ],
];

<?php
require_once __DIR__ . '/env_loader.php';

return [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'your-email@gmail.com',
    'password' => getenv('MAIL_PASSWORD') ?: '',
    'from_address' => 'your-email@gmail.com',
    'from_name' => 'Relief System - SMK Kota Masai 2',
    'app_url' => getenv('APP_BASE_URL') ?: 'https://your-domain.example/relief_system',
];

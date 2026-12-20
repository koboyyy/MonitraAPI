<?php

return [
    'mode' => env('QRIS_MODE', 'demo'),
    'expires_minutes' => (int) env('QRIS_EXPIRES_MINUTES', 30),
];

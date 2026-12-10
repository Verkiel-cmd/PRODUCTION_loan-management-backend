<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'https://loan-track-it.netlify.app'),

    'verification_expire_minutes' => (int) env('VERIFICATION_EXPIRE_MINUTES', 60),
];
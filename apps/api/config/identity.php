<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kunci Enkripsi Identitas (NIK/KK) — Phase 1B
    |--------------------------------------------------------------------------
    |
    | Kunci AES-256-GCM dan kunci HMAC blind index wajib berbeda, berasal dari
    | environment/secret manager, dan tidak disimpan di database atau source code.
    | Format yang diterima: 64 karakter hex (disarankan) atau base64 32 byte.
    |
    */

    'encryption_key' => env('IDENTITY_ENCRYPTION_KEY'),

    'hmac_key' => env('IDENTITY_HMAC_KEY'),

    // Versi kunci untuk envelope ciphertext; siap untuk rotasi bertahap.
    'key_version' => (int) env('IDENTITY_KEY_VERSION', 1),

];

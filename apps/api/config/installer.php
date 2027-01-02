<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Installer (SYS-01..06)
    |--------------------------------------------------------------------------
    |
    | Path dan batas waktu installer. Semua nilai di sini adalah konfigurasi
    | server, bukan input pengguna. Route installer tidak boleh menerima path
    | maupun nama command dari request.
    |
    */

    'env_path' => env('INSTALLER_ENV_PATH', base_path('.env')),

    'config_cache_path' => env('INSTALLER_CONFIG_CACHE_PATH', base_path('bootstrap/cache/config.php')),

    'lock_dir' => env('INSTALLER_LOCK_DIR', dirname(base_path())),

    'bootstrap_key_path' => env('INSTALLER_BOOTSTRAP_KEY_PATH', storage_path('framework/installer.key')),

    'frontend_url' => env('FRONTEND_URL'),

    // Guard khusus pengujian: secara default database test (rt_rw_digital_test)
    // ditolak sebagai target instalasi produksi. Test integrasi mengaktifkan
    // flag ini secara eksplisit di dalam proses test saja.
    'allow_test_database' => false,

    'process_lock_ttl_seconds' => 900,

    'nonce_ttl_seconds' => 3600,

    'rate_limit_per_minute' => 10,

];

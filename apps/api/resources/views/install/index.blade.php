<!DOCTYPE html>
<html lang="id" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RT RW Digital — Installer</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; }
        .step-card { margin-bottom: 1rem; }
        .nonce-field { display: none; }
    </style>
</head>
<body>
    <div class="container py-5">
        <h2 class="mb-4">RT RW Digital — Installer</h2>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(Route::has('install.compat') AND isset($checks))
            <div class="card step-compat p-4 mb-3">
                <h5 class="card-title">1. Cek Kompatibilitas Sistem</h5>
                <p class="card-text">PHP dan ekstensi terdeteksi:</p>
                <div class="row mt-2">
                    @foreach($checks as $check)
                        <div class="col-md-3 mb-1">
                            <div class="btn btn-sm {{ $check['ok'] ? 'btn-success' : 'btn-danger' }}">
                                {{ $check['ok'] ? 'OK' : 'GAGAL' }}
                            </div>
                            <small class="text-muted d-block mt-1">{{ $check['name'] }}</small>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-primary w-100 mt-3" onclick="window.location='/install/configure'">
                    Lanjutkan ke Konfigurasi
                </button>
            </div>
        @endif

        @if(Route::has('install.verify-connection'))
            <div class="card step-verify p-4 mb-3">
                <h5 class="card-title">3. Tes Koneksi Database</h5>
                <p class="card-text">Mengecek koneksi database dengan parameter di atas...</p>
                <button type="button" class="btn btn-primary w-100" onclick="testConnection()">
                    Tes Koneksi Sekarang
                </button>
                <div id="connection-result" class="mt-3"></div>
            </div>
        @endif

        <div class="card step-configure p-4 mb-3">
            <h5 class="card-title">2. Konfigurasi Aplikasi & Database</h5>
            <form id="installForm" method="POST" action="/install/configure">
                @csrf()
                <input type="hidden" name="nonce" value="{{ session()->get('install_nonce') ?? '' }}">
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Host</label>
                    <div class="col-sm-9"><input type="text" name="db_host" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Port</label>
                    <div class="col-sm-9"><input type="number" name="db_port" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Name</label>
                    <div class="col-sm-9"><input type="text" name="db_database" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Username</label>
                    <div class="col-sm-9"><input type="text" name="db_username" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Password</label>
                    <div class="col-sm-9"><input type="password" name="db_password" class="form-control"></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">SMTP Host (Opsional)</label>
                    <div class="col-sm-9"><input type="text" name="smtp_host" class="form-control"></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">SMTP Port</label>
                    <div class="col-sm-9"><input type="number" name="smtp_port" class="form-control" value="587"></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">SMTP Username</label>
                    <div class="col-sm-9"><input type="text" name="smtp_username" class="form-control"></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">SMTP Encryption</label>
                    <div class="col-sm-9"><input type="text" name="smtp_encryption" class="form-control" value="tls"></div>
                </div>
                <button type="submit" class="btn btn-primary w-100 mt-3">Simpan Konfigurasi</button>
            </form>
        </div>

        <script>
            function testConnection() {
                fetch('/install/verify-connection', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({
                        db_host: '{{ request('db_host') ?? 'localhost' }}',
                        db_port: {{ request('db_port') ?? 3306 }},
                        db_database: '{{ request('db_database') }}',
                        db_username: '{{ request('db_username') }}',
                        db_password: '{{ old('db_password') ?? '' }}'
                    })
                })
                .then(r => r.json())
                .then(d => {
                    document.getElementById('connection-result').innerHTML = d.status === 'connected'
                        ? '<div class="alert alert-success">Koneksi berhasil!</div>'
                        : '<div class="alert alert-danger">Gagal: ' + (d.message || '') + '</div>';
                });
            }
        </script>
    </div>
</body>
</html>

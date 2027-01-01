<!DOCTYPE html>
<html lang="id" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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

        <div class="card step-compat p-4 mb-3">
            <h5 class="card-title">1. Cek Kompatibilitas Sistem</h5>
            <p class="card-text">PHP dan ekstensi terdeteksi:</p>
            <div id="compat-result" class="mt-2"></div>
            <button type="button" class="btn btn-primary w-100 mt-3" onclick="loadCompat()">
                Cek Kompatibilitas
            </button>
        </div>

        <div class="card step-configure p-4 mb-3">
            <h5 class="card-title">2. Konfigurasi Aplikasi & Database</h5>
            <form id="configureForm" method="POST" action="{{ route('install.configure') }}">
                @csrf()
                <input type="hidden" name="nonce" value="{{ $nonce ?? '' }}">
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Host</label>
                    <div class="col-sm-9"><input type="text" name="db_host" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Database Port</label>
                    <div class="col-sm-9"><input type="number" name="db_port" class="form-control" value="3306" required></div>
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
                    <label class="col-sm-3 col-form-label">Application URL</label>
                    <div class="col-sm-9"><input type="url" name="app_url" class="form-control" value="http://localhost"></div>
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
                    <label class="col-sm-3 col-form-label">SMTP Password</label>
                    <div class="col-sm-9"><input type="password" name="smtp_password" class="form-control"></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">SMTP Encryption</label>
                    <div class="col-sm-9"><input type="text" name="smtp_encryption" class="form-control" value="tls"></div>
                </div>
                <button type="submit" class="btn btn-primary w-100 mt-3">Simpan Konfigurasi</button>
            </form>
        </div>

        <div class="card step-verify p-4 mb-3">
            <h5 class="card-title">3. Tes Koneksi Database</h5>
            <p class="card-text">Mengecek koneksi database dengan parameter di atas...</p>
            <button type="button" class="btn btn-primary w-100" onclick="testConnection()">
                Tes Koneksi Sekarang
            </button>
            <div id="connection-result" class="mt-3"></div>
        </div>

        <div class="card step-admin p-4 mb-3">
            <h5 class="card-title">4. Buat Administrator & RW</h5>
            <form id="adminForm" method="POST" action="{{ route('install.admin') }}">
                @csrf()
                <input type="hidden" name="nonce" value="{{ $nonce ?? '' }}">
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Username</label>
                    <div class="col-sm-9"><input type="text" name="username" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Email</label>
                    <div class="col-sm-9"><input type="email" name="email" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Password</label>
                    <div class="col-sm-9"><input type="password" name="password" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Konfirmasi Password</label>
                    <div class="col-sm-9"><input type="password" name="password_confirmation" class="form-control" required></div>
                </div>
                <div class="row mb-3">
                    <label class="col-sm-3 col-form-label">Kode RW</label>
                    <div class="col-sm-9"><input type="text" name="rw_code" class="form-control" required></div>
                </div>
                <button type="submit" class="btn btn-primary w-100 mt-3">Install</button>
            </form>
            <div id="admin-result" class="mt-3"></div>
        </div>

        <script>
            function loadCompat() {
                fetch('{{ route("install.compat") }}', {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json'
                    }
                })
                .then(r => r.json())
                .then(d => {
                    const result = document.getElementById('compat-result');
                    let html = '<div class="row">';
                    d.checks.forEach(check => {
                        html += '<div class="col-md-3 mb-1">';
                        html += '<div class="btn btn-sm ' + (check.ok ? 'btn-success' : 'btn-danger') + '">';
                        html += (check.ok ? 'OK' : 'GAGAL');
                        html += '</div>';
                        html += '<small class="text-muted d-block mt-1">' + check.name + '</small>';
                        html += '</div>';
                    });
                    html += '</div>';
                    result.innerHTML = html;
                });
            }

            function testConnection() {
                const form = document.getElementById('configureForm');
                const formData = new FormData(form);
                fetch('{{ route("install.verify-connection") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        db_host: formData.get('db_host'),
                        db_port: parseInt(formData.get('db_port')),
                        db_database: formData.get('db_database'),
                        db_username: formData.get('db_username'),
                        db_password: formData.get('db_password') || ''
                    })
                })
                .then(r => r.json())
                .then(d => {
                    const result = document.getElementById('connection-result');
                    if (d.status === 'connected') {
                        const div = document.createElement('div');
                        div.className = 'alert alert-success';
                        div.textContent = 'Koneksi berhasil!';
                        result.innerHTML = '';
                        result.appendChild(div);
                    } else {
                        const div = document.createElement('div');
                        div.className = 'alert alert-danger';
                        div.textContent = 'Gagal: ' + (d.message || 'Unknown error');
                        result.innerHTML = '';
                        result.appendChild(div);
                    }
                });
            }
        </script>
    </div>
</body>
</html>
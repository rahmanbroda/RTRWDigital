<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>RT RW Digital — Installer</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f5f6f8; color: #1f2933; margin: 0; }
        main { max-width: 760px; margin: 0 auto; padding: 1.5rem; }
        h1 { font-size: 1.5rem; }
        section.card { background: #fff; border: 1px solid #d8dee4; border-radius: 8px; padding: 1rem 1.25rem; margin-bottom: 1rem; }
        h2 { font-size: 1.1rem; margin-top: 0; }
        .checks { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 0.4rem; }
        .check { padding: 0.35rem 0.5rem; border-radius: 6px; font-size: 0.8rem; }
        .ok { background: #e3f9e5; color: #0f5132; }
        .fail { background: #fde8e8; color: #842029; }
        label { display: block; font-size: 0.85rem; margin-top: 0.6rem; }
        input, select { width: 100%; box-sizing: border-box; padding: 0.45rem; margin-top: 0.2rem; border: 1px solid #c3ccd5; border-radius: 6px; }
        button { margin-top: 0.9rem; padding: 0.55rem 1rem; border: none; border-radius: 6px; background: #1f6feb; color: #fff; cursor: pointer; }
        button:disabled { background: #9db4d0; cursor: not-allowed; }
        .message { margin-top: 0.75rem; padding: 0.55rem 0.75rem; border-radius: 6px; font-size: 0.9rem; display: none; }
        .message.error { display: block; background: #fde8e8; color: #842029; }
        .message.success { display: block; background: #e3f9e5; color: #0f5132; }
        .hidden { display: none; }
        small.hint { color: #52606d; }
    </style>
</head>
<body>
<main>
    <h1>RT RW Digital — Installer</h1>

    @if($processLocked ?? false)
        <section class="card" style="background:#fff8e1;border-color:#f0c36d;">
            <strong>Proses instalasi lain sedang berjalan.</strong>
            <p>Installer akan menolak permintaan bersamaan. Coba lagi setelah proses selesai.</p>
        </section>
    @endif

    <section class="card" id="compat-section">
        <h2>1. Cek Kompatibilitas Sistem</h2>
        <div class="checks">
            @foreach($checks as $check)
                <span class="check {{ $check['ok'] ? 'ok' : 'fail' }}">{{ $check['name'] }}: {{ $check['message'] }}</span>
            @endforeach
        </div>
    </section>

    <section class="card" id="configure-section">
        <h2>2. Konfigurasi Aplikasi &amp; Database</h2>
        <form id="configure-form">
            <label>Database Host
                <input type="text" name="db_host" required value="">
            </label>
            <label>Database Port
                <input type="number" name="db_port" required value="3306">
            </label>
            <label>Database Name
                <input type="text" name="db_database" required value="">
            </label>
            <label>Database Username
                <input type="text" name="db_username" required value="">
            </label>
            <label>Database Password
                <input type="password" name="db_password" autocomplete="off">
            </label>
            <label>APP URL
                <input type="text" name="app_url" required value="http://localhost">
            </label>
            <label>Frontend URL (opsional)
                <input type="text" name="frontend_url" placeholder="https://aplikasi.example.id">
            </label>
            <label>SMTP Host (opsional)
                <input type="text" name="smtp_host">
            </label>
            <label>SMTP Port
                <input type="number" name="smtp_port" value="587">
            </label>
            <label>SMTP Username
                <input type="text" name="smtp_username">
            </label>
            <label>SMTP Password
                <input type="password" name="smtp_password" autocomplete="off">
            </label>
            <label>SMTP Encryption
                <select name="smtp_encryption">
                    <option value="tls">tls</option>
                    <option value="ssl">ssl</option>
                </select>
            </label>
            <button type="submit">Simpan Konfigurasi</button>
            <div class="message" id="configure-message"></div>
        </form>
    </section>

    <section class="card hidden" id="connection-section">
        <h2>3. Tes Koneksi Database</h2>
        <small class="hint">Menguji koneksi memakai parameter yang baru disimpan.</small>
        <button type="button" id="test-connection">Tes Koneksi</button>
        <div class="message" id="connection-message"></div>
    </section>

    <section class="card hidden" id="admin-section">
        <h2>4. Akun Ketua RW &amp; Profil RW</h2>
        <form id="admin-form">
            <label>Username
                <input type="text" name="username" required>
            </label>
            <label>Email (opsional)
                <input type="email" name="email">
            </label>
            <label>Password
                <input type="password" name="password" required autocomplete="new-password">
            </label>
            <label>Konfirmasi Password
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>
            <label>Kode RW
                <input type="text" name="rw_code" required>
            </label>
            <label>Nama RW
                <input type="text" name="rw_name" required>
            </label>
            <button type="submit">Selesaikan Instalasi</button>
            <div class="message" id="admin-message"></div>
        </form>
    </section>

    <section class="card hidden" id="success-section">
        <h2>Instalasi Selesai</h2>
        <p>Installer telah dikunci. Halaman installer tidak dapat diakses lagi.</p>
    </section>
</main>

<script>
(function () {
    let nonce = @json($nonce);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    function postJson(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(Object.assign({ nonce: nonce }, payload)),
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (data) {
                return { ok: response.ok, status: response.status, data: data };
            }).catch(function () {
                return { ok: false, status: response.status, data: { message: 'Respons server tidak valid.' } };
            });
        });
    }

    function setMessage(element, text, kind) {
        element.className = 'message' + (kind ? ' ' + kind : '');
        element.textContent = text;
    }

    function updateNonce(data) {
        if (data && typeof data.nonce === 'string' && data.nonce.length > 0) {
            nonce = data.nonce;
        }
    }

    const configureForm = document.getElementById('configure-form');
    configureForm.addEventListener('submit', function (event) {
        event.preventDefault();
        const message = document.getElementById('configure-message');
        const payload = {};
        new FormData(configureForm).forEach(function (value, key) {
            payload[key] = value;
        });
        postJson('/install/configure', payload).then(function (result) {
            if (result.ok && result.data.status === 'configured') {
                updateNonce(result.data);
                setMessage(message, 'Konfigurasi tersimpan. Lanjutkan ke tes koneksi atau pembuatan akun.', 'success');
                document.getElementById('connection-section').classList.remove('hidden');
                document.getElementById('admin-section').classList.remove('hidden');
            } else {
                setMessage(message, (result.data && result.data.message) || 'Konfigurasi tidak valid.', 'error');
            }
        });
    });

    document.getElementById('test-connection').addEventListener('click', function () {
        const message = document.getElementById('connection-message');
        const payload = {};
        new FormData(configureForm).forEach(function (value, key) {
            payload[key] = value;
        });
        postJson('/install/verify-connection', payload).then(function (result) {
            if (result.ok && result.data.status === 'connected') {
                updateNonce(result.data);
                setMessage(message, 'Koneksi database berhasil.', 'success');
            } else {
                setMessage(message, (result.data && result.data.message) || 'Koneksi database gagal.', 'error');
            }
        });
    });

    const adminForm = document.getElementById('admin-form');
    adminForm.addEventListener('submit', function (event) {
        event.preventDefault();
        const message = document.getElementById('admin-message');
        const payload = {};
        new FormData(adminForm).forEach(function (value, key) {
            payload[key] = value;
        });
        postJson('/install/admin', payload).then(function (result) {
            if (result.ok && result.data.status === 'installed') {
                document.getElementById('configure-section').classList.add('hidden');
                document.getElementById('connection-section').classList.add('hidden');
                document.getElementById('admin-section').classList.add('hidden');
                document.getElementById('compat-section').classList.add('hidden');
                document.getElementById('success-section').classList.remove('hidden');
            } else {
                setMessage(message, (result.data && result.data.message) || 'Instalasi gagal.', 'error');
            }
        });
    });
})();
</script>
</body>
</html>

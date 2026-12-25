# Menjalankan backend Laravel di http://localhost:8000 (dari root repo)
Set-Location (Join-Path $PSScriptRoot '..\apps\api')
php artisan serve --host=127.0.0.1 --port=8000

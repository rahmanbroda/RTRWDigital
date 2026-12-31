<?php

namespace App\Providers;

use App\Models\Household;
use App\Models\KkClaim;
use App\Models\StoredFile;
use App\Models\User;
use App\Policies\HouseholdPolicy;
use App\Policies\KkClaimPolicy;
use App\Policies\StoredFilePolicy;
use App\Policies\UserPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Secure by default (PRD 13.1):
        // - Di luar produksi, Eloquent dibuat ketat untuk menangkap bug lebih awal:
        //   lazy loading, atribut yang tidak fillable, dan properti yang tidak ada.
        // - Di produksi, perintah database destruktif (migrate:fresh, db:wipe, dll.)
        //   diblokir agar data warga dan keuangan tidak terhapus tanpa sengaja.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Otorisasi Phase 1C: seluruh aturan fail-closed di Policy, tanpa Gate::before.
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Household::class, HouseholdPolicy::class);
        Gate::policy(KkClaim::class, KkClaimPolicy::class);
        Gate::policy(StoredFile::class, StoredFilePolicy::class);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\RoutesNotifications;
use Tests\TestCase;

/**
 * Phase 1A.3e — pengujian model `Notification` (domain in-app, BUKAN
 * facade/trait Laravel Notification): pemetaan tabel, kebijakan timestamp
 * (§4: baseline tanpa `updated_at` → `UPDATED_AT = null`, `created_at`
 * TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP), `$fillable` eksplisit
 * (id/created_at tidak fillable), cast (`read_at` & `created_at`
 * datetime), tanpa SoftDeletes, relasi maju `user()` (belongsTo) dan
 * relasi balik aditif `User::notifications()` (hasMany).
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman.
 */
class NotificationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_maps_to_expected_table_with_correct_timestamp_policy_and_no_soft_deletes(): void
    {
        $model = new Notification;

        $this->assertSame('notifications', $model->getTable(), 'Notification harus memetakan tabel notifications.');
        $this->assertTrue($model->usesTimestamps(), 'Notification harus memakai timestamp Eloquent.');
        $this->assertNull($model->getUpdatedAtColumn(), 'UPDATED_AT harus null (baseline tanpa updated_at).');
        $this->assertSame('created_at', $model->getCreatedAtColumn(), 'Kolom created_at harus standar.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(Notification::class), 'Notification tidak boleh memakai SoftDeletes.');
    }

    public function test_fillable_is_exact_and_excludes_id_and_created_at(): void
    {
        $expected = [
            'user_id',
            'notification_type',
            'title',
            'message',
            'target_type',
            'target_id',
            'priority',
            'read_at',
        ];

        $fillable = (new Notification)->getFillable();

        $this->assertSame($expected, $fillable, '$fillable Notification harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at'] as $column) {
            $this->assertNotContains($column, $fillable, "Notification.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_casts_match_specification(): void
    {
        $casts = (new Notification)->getCasts();

        $this->assertSame('datetime', $casts['read_at'] ?? null, 'Notification.read_at harus di-cast datetime.');
        $this->assertSame('datetime', $casts['created_at'] ?? null, 'Notification.created_at harus di-cast datetime.');

        // notification_type/priority/title/message/target TANPA cast otomatis
        // (nilai tetap string apa adanya; normalisasi huruf besar/kecil adalah
        // tanggung jawab Service Layer mengingat kolasi case-insensitive).
        foreach (['notification_type', 'priority', 'title', 'message', 'target_type', 'target_id'] as $column) {
            $this->assertArrayNotHasKey($column, $casts, "Notification.{$column} tidak boleh di-cast otomatis.");
        }
    }

    public function test_model_is_plain_eloquent_not_laravel_notification_replacement(): void
    {
        $model = new Notification;

        // Model domain Eloquent biasa — bukan pengganti facade/trait Laravel.
        $this->assertInstanceOf(Model::class, $model);
        $this->assertNotContains(Notifiable::class, class_uses_recursive(Notification::class), 'Notification tidak boleh memakai trait Notifiable Laravel sebagai pengganti model domain.');
        $this->assertNotContains(RoutesNotifications::class, class_uses_recursive(Notification::class), 'Notification tidak boleh memakai trait RoutesNotifications.');
    }

    public function test_user_relation_with_fixture(): void
    {
        $user = User::create(['username' => 'penerima-notif-model', 'password' => 'nilai-uji-aman']);

        $notification = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'Laporan SOS baru',
            'message' => 'Warga melaporkan kebutuhan darurat.',
            'target_type' => 'sos_request',
            'target_id' => 1,
            'priority' => 'urgent',
        ]);

        $fresh = $notification->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->user());
        $this->assertSame($user->id, $fresh->user?->id);
        $this->assertSame('sos.created', $fresh->notification_type);
        $this->assertSame('urgent', $fresh->priority);
        $this->assertSame('sos_request', $fresh->target_type);
        $this->assertSame(1, $fresh->target_id);
        $this->assertNull($fresh->read_at, 'read_at harus null sebelum ditandai dibaca.');
        $this->assertInstanceOf(CarbonInterface::class, $fresh->created_at, 'created_at harus di-cast datetime.');
    }

    public function test_back_relation_on_user_returns_notifications(): void
    {
        $user = User::create(['username' => 'penerima-notif-balik', 'password' => 'nilai-uji-aman']);
        $other = User::create(['username' => 'penerima-notif-balik-2', 'password' => 'nilai-uji-aman']);

        Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'SOS 1',
            'message' => 'Pesan 1.',
            'priority' => 'urgent',
        ]);
        Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC 1',
            'message' => 'Pesan 2.',
            'priority' => 'normal',
        ]);
        Notification::create([
            'user_id' => $other->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC 2',
            'message' => 'Pesan 3.',
            'priority' => 'normal',
        ]);

        $this->assertInstanceOf(HasMany::class, $user->notifications());
        $this->assertCount(2, $user->notifications, 'User pertama harus punya 2 notifikasi.');
        $this->assertCount(1, $other->notifications, 'User kedua harus punya 1 notifikasi.');
        $this->assertSame(
            ['sos.created', 'dcc.finding_created'],
            $user->notifications()->orderBy('id')->pluck('notification_type')->all(),
            'Notifikasi per penerima harus terpisah (satu baris per penerima — U-06).'
        );
    }

    public function test_mark_as_read_does_not_touch_other_notifications(): void
    {
        $user = User::create(['username' => 'penerima-notif-read', 'password' => 'nilai-uji-aman']);

        $first = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'SOS lama',
            'message' => 'Pesan lama.',
            'priority' => 'urgent',
        ]);
        $second = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC baru',
            'message' => 'Pesan baru.',
            'priority' => 'normal',
        ]);

        // U-06: membuka daftar TIDAK otomatis menandai semua terbaca; hanya
        // notifikasi yang ditandai eksplisit yang memiliki read_at.
        $first->update(['read_at' => now()]);

        $this->assertNotNull($first->fresh()->read_at, 'Notifikasi yang ditandai harus memiliki read_at.');
        $this->assertNull($second->fresh()->read_at, 'Notifikasi lain tidak boleh ikut ditandai otomatis.');
    }
}

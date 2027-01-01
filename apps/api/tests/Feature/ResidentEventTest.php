<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Phase1CFixtures;
use Tests\Support\Phase1DFixtures;
use Tests\TestCase;

/**
 * Phase 1D - WRG-06/07/08: peristiwa kelahiran, kematian, pindah masuk/keluar,
 * penggantian kepala keluarga, otorisasi lintas peran/RT/RW, dan keamanan
 * identitas pada payload/audit.
 */
class ResidentEventTest extends TestCase
{
    use Phase1CFixtures;
    use Phase1DFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_birth_event_adds_encrypted_member_and_rejects_duplicates(): void
    {
        $ctx = $this->makePhase1DContext();
        $nik = $this->uniqueDigits(16);
        $phone = '0813-1111-2222';

        $response = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                'event_type' => 'birth',
                'event_date' => '2026-03-10',
                'notes' => 'Kelahiran anak pertama',
                'new_resident' => [
                    'nik' => $nik,
                    'full_name' => 'Bayi Baru Lahir',
                    'gender' => 'p',
                    'birth_place' => 'Bandung',
                    'birth_date' => '2026-03-01',
                    'relationship_to_head' => 'anak',
                    'phone' => $phone,
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'birth')
            ->assertJsonPath('data.eventDate', '2026-03-10')
            ->assertJsonPath('data.originAddress', null)
            ->assertJsonPath('data.destinationAddress', null)
            ->assertJsonPath('data.resident.fullName', 'Bayi Baru Lahir')
            ->assertJsonPath('data.resident.residentStatus', 'active')
            ->assertJsonPath('data.resident.householdId', (int) $ctx['householdA1']->getKey());

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($nik, $body);
        $this->assertStringNotContainsString('081311112222', $body);
        $this->assertStringNotContainsString('6281311112222', $body);
        $this->assertStringNotContainsString('nik_ciphertext', $body);
        $this->assertStringNotContainsString('phone_ciphertext', $body);
        $this->assertIsString($response->json('data.resident.maskedNik'));
        $this->assertStringEndsWith(substr($nik, -4), (string) $response->json('data.resident.maskedNik'));

        $residentId = (int) $response->json('data.residentId');
        $resident = Resident::query()->findOrFail($residentId);
        $residentRow = DB::table('residents')->where('id', $residentId)->first();
        $identity = app(IdentityService::class);

        $this->assertSame((int) $ctx['householdA1']->getKey(), (int) $resident->household_id);
        $this->assertSame('P', $resident->gender);
        $this->assertSame('anak', $resident->relationship_to_head);
        $this->assertSame($nik, $identity->decryptCiphertext((string) $residentRow->nik_ciphertext));
        $this->assertSame($identity->identity($nik)['hmac'], (string) $residentRow->nik_hmac);
        $this->assertSame(
            $identity->phone($phone)['normalized'],
            $identity->decryptCiphertext((string) $residentRow->phone_ciphertext),
        );

        $event = ResidentEvent::query()->whereKey((int) $response->json('data.id'))->firstOrFail();
        $this->assertSame('birth', $event->event_type);
        $this->assertSame($residentId, (int) $event->resident_id);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $event->recorded_by);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'resident_event.birth_recorded',
            'entity_type' => 'resident_events',
            'entity_id' => $event->getKey(),
        ]);

        $audit = DB::table('audit_logs')->where('action', 'resident_event.birth_recorded')->first();
        $this->assertStringNotContainsString($nik, (string) $audit->after_data);
        $this->assertStringNotContainsString('081311112222', (string) $audit->after_data);

        // Peristiwa tampil di riwayat warga.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/residents/{$residentId}/events")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.eventType', 'birth');

        // Kelahiran tanpa data anggota baru ditolak oleh validasi.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                'event_type' => 'birth',
                'event_date' => '2026-03-11',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // Anggota baru tidak boleh ditetapkan sebagai kepala kedua.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                'event_type' => 'birth',
                'event_date' => '2026-03-11',
                'new_resident' => [
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'Kepala Kedua',
                    'is_household_head' => true,
                ],
            ])
            ->assertUnprocessable();

        // NIK duplikat gagal atomik: tidak ada anggota/peristiwa tambahan.
        $eventCount = ResidentEvent::query()->count();
        $residentCount = Resident::query()->count();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                'event_type' => 'birth',
                'event_date' => '2026-03-12',
                'new_resident' => [
                    'nik' => $nik,
                    'full_name' => 'Duplikat NIK',
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_NIK');

        $this->assertSame($eventCount, ResidentEvent::query()->count());
        $this->assertSame($residentCount, Resident::query()->count());
    }

    public function test_death_event_sets_deceased_and_head_death_requires_replacement(): void
    {
        $ctx = $this->makePhase1DContext();
        $household = $ctx['householdA1'];
        $head = $ctx['headA1'];
        $member = $ctx['memberA1'];

        // Target warga harus anggota KK yang benar.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-01',
                'resident_id' => $ctx['headA2']->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // Kematian anggota biasa.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-01',
                'resident_id' => $member->getKey(),
                'notes' => 'Sakit',
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'death')
            ->assertJsonPath('data.resident.residentStatus', 'deceased');

        $this->assertSame('deceased', $member->refresh()->resident_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'resident_event.death_recorded',
            'entity_type' => 'resident_events',
        ]);

        // Peristiwa ganda dan pindah keluar untuk warga meninggal ditolak.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-02',
                'resident_id' => $member->getKey(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RESIDENT_STATUS_INVALID');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-04-02',
                'resident_id' => $member->getKey(),
                'destination_address' => 'Alamat lain',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RESIDENT_STATUS_INVALID');

        // Kematian kepala keluarga wajib menyertakan pengganti.
        $replacement = $this->makeResident($ctx['rwA'], $household, $this->uniqueDigits(16), 'Pengganti Kepala');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-03',
                'resident_id' => $head->getKey(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REPLACEMENT_REQUIRED');

        $this->assertSame('active', $head->refresh()->resident_status);
        $this->assertDatabaseMissing('resident_events', [
            'resident_id' => $head->getKey(),
            'event_type' => 'death',
        ]);

        // Pengganti harus warga lain yang masih aktif pada KK yang sama.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-03',
                'resident_id' => $head->getKey(),
                'replacement_head_resident_id' => $head->getKey(),
            ])
            ->assertUnprocessable();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-03',
                'resident_id' => $head->getKey(),
                'replacement_head_resident_id' => $ctx['headA2']->getKey(),
            ])
            ->assertUnprocessable();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-03',
                'resident_id' => $head->getKey(),
                'replacement_head_resident_id' => $member->getKey(),
            ])
            ->assertUnprocessable(); // anggota sudah meninggal

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'death',
                'event_date' => '2026-04-03',
                'resident_id' => $head->getKey(),
                'replacement_head_resident_id' => $replacement->getKey(),
                'notes' => 'Kepala meninggal',
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'death')
            ->assertJsonPath('data.resident.residentStatus', 'deceased');

        $this->assertSame('deceased', $head->refresh()->resident_status);
        $this->assertFalse((bool) $head->is_household_head);
        $this->assertTrue((bool) $replacement->refresh()->is_household_head);
        $this->assertSame((int) $replacement->getKey(), (int) $household->refresh()->head_resident_id);
        $this->assertSame('active', $household->household_status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'household.head_replaced',
            'entity_type' => 'households',
            'entity_id' => $household->getKey(),
        ]);

        // Riwayat peristiwa tetap utuh dan dapat dibaca.
        $events = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/households/{$household->getKey()}/events")
            ->assertOk();
        $this->assertSame(2, (int) $events->json('meta.total'));
        $this->assertSame(
            [(int) $head->getKey(), (int) $member->getKey()],
            collect($events->json('data'))->pluck('residentId')->sort()->values()->all(),
        );

        $deathEvent = ResidentEvent::query()
            ->where('resident_id', $head->getKey())
            ->where('event_type', 'death')
            ->firstOrFail();

        $this->assertFalse(Gate::forUser($ctx['ketuaRwA'])->allows('update', $deathEvent));
        $this->assertFalse(Gate::forUser($ctx['ketuaRwA'])->allows('delete', $deathEvent));
    }

    public function test_move_in_records_origin_links_or_creates_resident_and_enforces_scope(): void
    {
        $ctx = $this->makePhase1DContext();
        $target = $ctx['householdA1'];
        $source = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $mover = $this->makeResident($ctx['rwA'], $source, $this->uniqueDigits(16), 'Warga Pindah Masuk');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-01',
                'resident_id' => $mover->getKey(),
                'origin_address' => 'Jalan Asal No. 5, RT 02',
                'destination_address' => 'Jalan Tujuan No. 1',
                'destination_rt_id' => $ctx['rtA1']->getKey(),
                'notes' => 'Pindah masuk dari luar',
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'move_in')
            ->assertJsonPath('data.originAddress', 'Jalan Asal No. 5, RT 02')
            ->assertJsonPath('data.destinationAddress', 'Jalan Tujuan No. 1')
            ->assertJsonPath('data.destinationRtId', (int) $ctx['rtA1']->getKey())
            ->assertJsonPath('data.residentId', (int) $mover->getKey())
            ->assertJsonPath('data.resident.householdId', (int) $target->getKey());

        $this->assertSame((int) $target->getKey(), (int) $mover->refresh()->household_id);
        $this->assertSame('active', $mover->resident_status);
        $this->assertFalse((bool) $mover->is_household_head);

        // Warga yang sudah ada di KK tujuan ditolak.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-02',
                'resident_id' => $ctx['headA1']->getKey(),
                'origin_address' => 'Alamat lain',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RESIDENT_ALREADY_IN_HOUSEHOLD');

        // Pindah masuk dari KK di RT lain harus ditolak untuk Ketua RT target;
        // Sekretaris RW boleh karena berwenang pada kedua RT.
        $sourceRtA2 = $this->makeHousehold($ctx['rwA'], $ctx['rtA2'], $this->uniqueDigits(16));
        $crossRtMover = $this->makeResident($ctx['rwA'], $sourceRtA2, $this->uniqueDigits(16), 'Pindah Lintas RT');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-03',
                'resident_id' => $crossRtMover->getKey(),
                'origin_address' => 'Alamat RT lain',
            ])
            ->assertForbidden();

        $this->assertSame((int) $sourceRtA2->getKey(), (int) $crossRtMover->refresh()->household_id);

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-03',
                'resident_id' => $crossRtMover->getKey(),
                'origin_address' => 'Alamat RT lain',
            ])
            ->assertCreated();

        $this->assertSame((int) $target->getKey(), (int) $crossRtMover->refresh()->household_id);

        // Kepala KK asal tidak dapat dipindahkan tanpa pengganti.
        $headSource = $this->makeHouseholdWithHead($ctx['rwA'], $ctx['rtA1'], null, 'Kepala Sumber');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-04',
                'resident_id' => $headSource['head']->getKey(),
                'origin_address' => 'Alamat sumber',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        $this->assertSame((int) $headSource['household']->getKey(), (int) $headSource['head']->refresh()->household_id);

        // Pindah masuk warga baru (domisili baru) + enkripsi identitas.
        $newNik = $this->uniqueDigits(16);
        $newPhone = '0814-2222-3333';

        $newResponse = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-05',
                'origin_address' => 'Desa Seberang',
                'destination_address' => 'Jalan Tujuan No. 9',
                'destination_rt_id' => $ctx['rtA1']->getKey(),
                'new_resident' => [
                    'nik' => $newNik,
                    'full_name' => 'Warga Baru Domisili',
                    'gender' => 'L',
                    'phone' => $newPhone,
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'move_in')
            ->assertJsonPath('data.originAddress', 'Desa Seberang')
            ->assertJsonPath('data.resident.fullName', 'Warga Baru Domisili')
            ->assertJsonPath('data.resident.householdId', (int) $target->getKey());

        $newBody = (string) $newResponse->getContent();
        $this->assertStringNotContainsString($newNik, $newBody);
        $this->assertStringNotContainsString('081422223333', $newBody);
        $this->assertIsString($newResponse->json('data.resident.maskedNik'));

        $newResident = Resident::query()->findOrFail((int) $newResponse->json('data.residentId'));
        $this->assertSame((int) $target->getKey(), (int) $newResident->household_id);
        $this->assertSame($newNik, app(IdentityService::class)->decryptCiphertext(
            (string) DB::table('residents')->where('id', $newResident->id)->value('nik_ciphertext'),
        ));

        // Validasi: alamat asal wajib, RT tujuan harus satu RW, KK tidak aktif.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-06',
                'new_resident' => [
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'Tanpa Alamat Asal',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-06',
                'origin_address' => 'Desa Seberang',
                'destination_rt_id' => $ctx['rtB1']->getKey(),
                'new_resident' => [
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'RT Beda RW',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $inactiveHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16), [
            'household_status' => 'moved_out',
        ]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$inactiveHousehold->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-06',
                'origin_address' => 'Desa Seberang',
                'new_resident' => [
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'Ke KK Nonaktif',
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSEHOLD_INACTIVE');

        $eventCount = ResidentEvent::query()->count();
        $residentCount = Resident::query()->count();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$target->getKey()}/events", [
                'event_type' => 'move_in',
                'event_date' => '2026-05-07',
                'origin_address' => 'Desa Seberang',
                'new_resident' => [
                    'nik' => $newNik,
                    'full_name' => 'Duplikat NIK Pindah',
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_NIK');

        $this->assertSame($eventCount, ResidentEvent::query()->count());
        $this->assertSame($residentCount, Resident::query()->count());
    }

    public function test_move_out_updates_status_destination_household_and_requires_head_replacement(): void
    {
        $ctx = $this->makePhase1DContext();
        $household = $ctx['householdA1'];

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-01',
                'resident_id' => $ctx['memberA1']->getKey(),
                'destination_address' => 'Jalan Tujuan No. 20',
                'destination_rt_id' => $ctx['rtA2']->getKey(),
                'notes' => 'Pindah tugas',
            ])
            ->assertCreated()
            ->assertJsonPath('data.eventType', 'move_out')
            ->assertJsonPath('data.destinationAddress', 'Jalan Tujuan No. 20')
            ->assertJsonPath('data.destinationRtId', (int) $ctx['rtA2']->getKey())
            ->assertJsonPath('data.destinationRt.id', (int) $ctx['rtA2']->getKey())
            ->assertJsonPath('data.destinationRt.rtNumber', '02')
            ->assertJsonPath('data.resident.residentStatus', 'moved_out');

        $this->assertSame('moved_out', $ctx['memberA1']->refresh()->resident_status);
        $this->assertSame('active', $household->refresh()->household_status);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$household->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-02',
                'resident_id' => $ctx['memberA1']->getKey(),
                'destination_address' => 'Alamat lain',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RESIDENT_STATUS_INVALID');

        // Kepala keluarga pada KK baru: wajib pengganti sebelum pindah keluar.
        $fresh = $this->makeHouseholdWithHead($ctx['rwA'], $ctx['rtA1'], null, 'Kepala Pindah');
        $freshHousehold = $fresh['household'];
        $freshHead = $fresh['head'];
        $freshMember = $this->makeResident($ctx['rwA'], $freshHousehold, $this->uniqueDigits(16), 'Pengganti');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$freshHousehold->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-03',
                'resident_id' => $freshHead->getKey(),
                'destination_address' => 'Alamat tujuan',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REPLACEMENT_REQUIRED');

        $this->assertSame('active', $freshHead->refresh()->resident_status);
        $this->assertSame((int) $freshHead->getKey(), (int) $freshHousehold->refresh()->head_resident_id);

        // Validasi alamat tujuan wajib dan RT tujuan satu RW.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$freshHousehold->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-04',
                'resident_id' => $freshMember->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$freshHousehold->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-04',
                'resident_id' => $freshMember->getKey(),
                'destination_address' => 'Luar RW',
                'destination_rt_id' => $ctx['rtB1']->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$freshHousehold->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-04',
                'resident_id' => $freshHead->getKey(),
                'destination_address' => 'Alamat tujuan',
                'replacement_head_resident_id' => $freshMember->getKey(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.resident.residentStatus', 'moved_out');

        $this->assertSame('moved_out', $freshHead->refresh()->resident_status);
        $this->assertFalse((bool) $freshHead->is_household_head);
        $this->assertTrue((bool) $freshMember->refresh()->is_household_head);
        $this->assertSame((int) $freshMember->getKey(), (int) $freshHousehold->refresh()->head_resident_id);
        $this->assertSame('active', $freshHousehold->household_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'household.head_replaced',
            'entity_type' => 'households',
            'entity_id' => $freshHousehold->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'resident_event.move_out_recorded',
            'entity_type' => 'resident_events',
        ]);

        // KK tanpa kepala: pindah keluarnya anggota terakhir menandai KK pindah.
        $emptyHeadHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $onlyResident = $this->makeResident($ctx['rwA'], $emptyHeadHousehold, $this->uniqueDigits(16), 'Anggota Terakhir');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/households/{$emptyHeadHousehold->getKey()}/events", [
                'event_type' => 'move_out',
                'event_date' => '2026-06-05',
                'resident_id' => $onlyResident->getKey(),
                'destination_address' => 'Alamat pindah terakhir',
            ])
            ->assertCreated();

        $emptyHeadHousehold->refresh();
        $this->assertSame('moved_out', $emptyHeadHousehold->household_status);
        $this->assertSame('2026-06-05', $emptyHeadHousehold->moved_out_at?->toDateString());

        // Riwayat peristiwa tidak hilang.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/residents/{$onlyResident->getKey()}/events")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.eventType', 'move_out');
    }

    public function test_event_authorization_scope_filters_and_masked_payloads(): void
    {
        $ctx = $this->makePhase1DContext();

        $eventA1 = $this->makeResidentEvent($ctx['headA1'], $ctx['ketuaRtA1'], 'move_in', [
            'event_date' => '2026-07-01',
            'origin_address' => 'Alamat asal A1',
        ]);
        $eventA2 = $this->makeResidentEvent($ctx['headA2'], $ctx['ketuaRtA2'], 'move_in', [
            'event_date' => '2026-07-02',
            'origin_address' => 'Alamat asal A2',
        ]);

        // Semua peran pengurus berwenang melihat sesuai scope.
        foreach ([
            $ctx['ketuaRwA'],
            $ctx['sekretarisRwA'],
            $ctx['bendaharaRwA'],
        ] as $rwViewer) {
            $this->actingAsUser($rwViewer)
                ->getJson('/api/v1/events')
                ->assertOk()
                ->assertJsonPath('meta.total', 2);
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $eventA1->getKey());

        $this->actingAsUser($ctx['sekretarisRtA1'])
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAsUser($ctx['bendaharaRtA1'])
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAsUser($ctx['ketuaRtA2'])
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $eventA2->getKey());

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // Warga tidak memiliki akses peristiwa warga.
        foreach ([$ctx['ownerA1'], $ctx['otherWargaA1']] as $warga) {
            $this->actingAsUser($warga)->getJson('/api/v1/events')->assertForbidden();
            $this->actingAsUser($warga)->getJson("/api/v1/events/{$eventA1->getKey()}")->assertForbidden();
            $this->actingAsUser($warga)
                ->getJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events")
                ->assertForbidden();
            $this->actingAsUser($warga)
                ->getJson("/api/v1/residents/{$ctx['memberA1']->getKey()}/events")
                ->assertForbidden();
        }

        // Detail mengikuti scope.
        foreach ([
            $ctx['ketuaRwA'],
            $ctx['sekretarisRwA'],
            $ctx['bendaharaRwA'],
            $ctx['ketuaRtA1'],
            $ctx['sekretarisRtA1'],
            $ctx['bendaharaRtA1'],
        ] as $viewer) {
            $this->actingAsUser($viewer)
                ->getJson("/api/v1/events/{$eventA1->getKey()}")
                ->assertOk();
        }

        foreach ([$ctx['ketuaRtA2'], $ctx['ketuaRwB']] as $denied) {
            $this->actingAsUser($denied)
                ->getJson("/api/v1/events/{$eventA1->getKey()}")
                ->assertForbidden();
        }

        // Filter event_type dan resident_id.
        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson("/api/v1/events?resident_id={$ctx['headA2']->getKey()}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $eventA2->getKey());

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/events?event_type=birth')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/events?event_type=tidak-valid')
            ->assertUnprocessable();

        // Daftar peristiwa per KK dan per warga.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $eventA1->getKey());

        $this->actingAsUser($ctx['ketuaRtA2'])
            ->getJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/residents/{$ctx['headA1']->getKey()}/events")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAsUser($ctx['ketuaRtA2'])
            ->getJson("/api/v1/residents/{$ctx['headA1']->getKey()}/events")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson("/api/v1/residents/{$ctx['headA1']->getKey()}/events")
            ->assertForbidden();

        // Payload hanya memuat NIK ter-mask, tidak pernah identitas mentah.
        $show = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson("/api/v1/events/{$eventA1->getKey()}")
            ->assertOk();
        $showBody = (string) $show->getContent();
        $this->assertStringNotContainsString($ctx['headNikA1'], $showBody);
        $this->assertStringNotContainsString('nik_ciphertext', $showBody);
        $this->assertStringNotContainsString('kk_number', $showBody);
        $this->assertIsString($show->json('data.resident.maskedNik'));
        $this->assertStringEndsWith(substr($ctx['headNikA1'], -4), (string) $show->json('data.resident.maskedNik'));

        // Matriks pencatatan: Sekretaris RW, Ketua/Sekretaris RT sendiri; lainnya ditolak.
        foreach ([
            $ctx['ketuaRwA'],
            $ctx['bendaharaRwA'],
            $ctx['bendaharaRtA1'],
            $ctx['ownerA1'],
            $ctx['ketuaRtA2'],
            $ctx['ketuaRwB'],
        ] as $denied) {
            $this->actingAsUser($denied)
                ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                    'event_type' => 'birth',
                    'event_date' => '2026-07-10',
                    'new_resident' => [
                        'nik' => $this->uniqueDigits(16),
                        'full_name' => 'Ditolak',
                    ],
                ])
                ->assertForbidden();
        }

        // Ketua RT RT lain tidak boleh mencatat pada KK RT ini.
        $this->actingAsUser($ctx['ketuaRtA2'])
            ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                'event_type' => 'birth',
                'event_date' => '2026-07-10',
                'new_resident' => [
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'Ditolak Lintas RT',
                ],
            ])
            ->assertForbidden();

        foreach ([$ctx['sekretarisRwA'], $ctx['ketuaRtA1'], $ctx['sekretarisRtA1']] as $allowed) {
            $this->actingAsUser($allowed)
                ->postJson("/api/v1/households/{$ctx['householdA1']->getKey()}/events", [
                    'event_type' => 'birth',
                    'event_date' => '2026-07-11',
                    'new_resident' => [
                        'nik' => $this->uniqueDigits(16),
                        'full_name' => 'Diizinkan '.$allowed->username,
                    ],
                ])
                ->assertCreated();
        }

        // Data tidak konsisten gagal-tertutup pada daftar dan detail.
        $badHousehold = Household::create([
            'rw_id' => $ctx['rwA']->getKey(),
            'rt_id' => $ctx['rtB1']->getKey(),
            'household_status' => 'active',
        ]);
        $badResident = $this->makeResident($ctx['rwA'], $badHousehold, $this->uniqueDigits(16), 'Warga Rusak');
        $badEvent = $this->makeResidentEvent($badResident, $ctx['ketuaRwA'], 'move_in', [
            'origin_address' => 'Alamat',
        ]);

        $list = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/events')
            ->assertOk();
        $this->assertNotContains(
            (int) $badEvent->getKey(),
            collect($list->json('data'))->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        );

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson("/api/v1/events/{$badEvent->getKey()}")
            ->assertForbidden();
    }
}

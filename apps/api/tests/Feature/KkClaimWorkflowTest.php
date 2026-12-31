<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\KkClaim;
use App\Models\Resident;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use App\Services\IdentityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — AUT-02/AUT-05: klaim KK mandiri (existing & new_household),
 * validasi HMAC KK/NIK, lock unik, workflow verifikasi Ketua RT, revisi,
 * penarikan, isolasi visibilitas, dan penyamaran identitas.
 */
class KkClaimWorkflowTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    private const KK_EXISTING = '3201010101010001';

    private const NIK_EXISTING = '3201010101010002';

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_existing_claim_uses_hmac_match_stays_pending_and_locks_household(): void
    {
        $context = $this->makeRegionContext();
        $household = $this->makeHousehold($context['rwA'], $context['rtA1'], self::KK_EXISTING);
        $this->makeResident($context['rwA'], $household, self::NIK_EXISTING, 'Kepala Keluarga');

        $response = $this->postJson(
            '/api/v1/auth/register',
            $this->registrationPayload($context['rtA1'], self::KK_EXISTING, self::NIK_EXISTING),
        );

        $response->assertCreated()
            ->assertJsonPath('data.account.status', User::STATUS_PENDING)
            ->assertJsonPath('data.claim.status', KkClaim::STATUS_PENDING)
            ->assertJsonPath('data.claim.claimType', KkClaim::TYPE_EXISTING)
            ->assertJsonPath('data.claim.requestedHouseholdId', (int) $household->getKey())
            ->assertJsonPath('data.claim.requestedRtId', (int) $context['rtA1']->getKey())
            ->assertJsonPath('data.claim.maskedKk', '3201********0001')
            ->assertJsonPath('data.claim.maskedNik', '3201********0002');

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString(self::KK_EXISTING, $body);
        $this->assertStringNotContainsString(self::NIK_EXISTING, $body);
        $this->assertStringNotContainsString('ciphertext', $body);
        $this->assertStringNotContainsString('hmac', $body);
        $this->assertStringNotContainsString('KlaimAman123!', $body);

        $user = User::query()->where('username', $response->json('data.account.username'))->firstOrFail();
        $claim = KkClaim::query()->where('user_id', $user->getKey())->firstOrFail();

        $this->assertSame(User::STATUS_PENDING, $user->account_status);
        $this->assertNull($user->household_id);
        $this->assertTrue(Hash::check('KlaimAman123!', (string) $user->getAttribute('password')));
        $this->assertStringNotContainsString('KlaimAman123!', (string) $user->getRawOriginal('password'));

        $identity = app(IdentityService::class);
        $expectedKkHmac = $identity->hmac(self::KK_EXISTING);
        $expectedNikHmac = $identity->hmac(self::NIK_EXISTING);

        $this->assertSame(KkClaim::STATUS_PENDING, $claim->status);
        $this->assertSame((int) $household->getKey(), (int) $claim->requested_household_id);
        $this->assertSame((int) $household->getKey(), (int) $claim->active_household_id);
        $this->assertNull($claim->active_claim_hmac);
        $this->assertSame($expectedKkHmac, $claim->requested_kk_hmac);
        $this->assertSame($expectedNikHmac, $claim->claimant_nik_hmac);
        $this->assertSame(32, strlen((string) $claim->requested_kk_hmac));
        $this->assertSame(32, strlen((string) $claim->claimant_nik_hmac));
        $this->assertStringStartsWith('gcm:v1:1:', (string) $claim->requested_kk_ciphertext);
        $this->assertStringStartsWith('gcm:v1:1:', (string) $claim->claimant_nik_ciphertext);
        $this->assertStringNotContainsString(self::KK_EXISTING, (string) $claim->requested_kk_ciphertext);
        $this->assertStringNotContainsString(self::NIK_EXISTING, (string) $claim->claimant_nik_ciphertext);
        $this->assertNotSame($claim->requested_kk_ciphertext, $claim->claimant_nik_ciphertext);
        $this->assertSame(self::KK_EXISTING, $identity->decryptCiphertext((string) $claim->requested_kk_ciphertext));
        $this->assertSame(self::NIK_EXISTING, $identity->decryptCiphertext((string) $claim->claimant_nik_ciphertext));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'account.registered',
            'entity_type' => 'users',
            'entity_id' => $user->getKey(),
            'rw_id' => $context['rwA']->getKey(),
            'rt_id' => $context['rtA1']->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kk_claim.created',
            'entity_type' => 'kk_claims',
            'entity_id' => $claim->getKey(),
        ]);
        $this->assertAuditRowsDoNotContain([
            self::KK_EXISTING,
            self::NIK_EXISTING,
            'KlaimAman123!',
            (string) $claim->requested_kk_ciphertext,
            (string) $claim->claimant_nik_ciphertext,
            bin2hex((string) $claim->requested_kk_hmac),
            bin2hex((string) $claim->claimant_nik_hmac),
        ]);

        // Akun pending belum boleh login sebelum approval.
        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->username,
            'password' => 'KlaimAman123!',
        ])->assertUnauthorized();
        $this->assertSame('AUTH_FAILED', $login->json('code'));
        $this->assertFalse(Auth::guard('web')->check());

        // Hanya Ketua RT pada RT tujuan yang boleh memverifikasi.
        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA1']);
        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA2']);
        $sekretarisRtA1 = $this->makeUser();
        $this->assignRole($sekretarisRtA1, Role::CODE_SEKRETARIS_RT, $context['rwA'], $context['rtA1']);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $context['rwA']);
        $ketuaRtB = $this->makeUser();
        $this->assignRole($ketuaRtB, Role::CODE_KETUA_RT, $context['rwB'], $context['rtB1']);

        foreach ([$ketuaRtA2, $sekretarisRtA1, $ketuaRwA, $ketuaRtB] as $deniedReviewer) {
            $this->actingAsUser($deniedReviewer)
                ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", ['action' => 'approve'])
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        $householdsBefore = Household::query()->count();
        $residentsBefore = Resident::query()->count();

        $review = $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_APPROVED)
            ->assertJsonPath('data.approvedHouseholdId', (int) $household->getKey());

        $this->assertSame($householdsBefore, Household::query()->count());
        $this->assertSame($residentsBefore, Resident::query()->count());
        $this->assertNotNull($review->json('data.reviewedAt'));

        $claim->refresh();
        $user->refresh();
        $this->assertSame(KkClaim::STATUS_APPROVED, $claim->status);
        $this->assertSame((int) $household->getKey(), (int) $claim->approved_household_id);
        $this->assertSame((int) $household->getKey(), (int) $claim->active_household_id);
        $this->assertNull($claim->active_claim_hmac);
        $this->assertSame((int) $ketuaRtA1->getKey(), (int) $claim->reviewed_by);

        $this->assertSame(User::STATUS_ACTIVE, $user->account_status);
        $this->assertSame((int) $household->getKey(), (int) $user->household_id);
        $this->assertTrue($user->hasRole(Role::CODE_WARGA));
        $this->assertSame(1, UserRole::query()->where('user_id', $user->getKey())->count());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kk_claim.approved',
            'entity_type' => 'kk_claims',
            'entity_id' => $claim->getKey(),
            'user_id' => $ketuaRtA1->getKey(),
            'rw_id' => $context['rwA']->getKey(),
            'rt_id' => $context['rtA1']->getKey(),
        ]);
        $this->assertAuditRowsDoNotContain([
            self::KK_EXISTING,
            self::NIK_EXISTING,
            (string) $claim->requested_kk_ciphertext,
            (string) $claim->claimant_nik_ciphertext,
        ]);

        // Approval kedua pada klaim yang sama ditolak (state invalid).
        $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", ['action' => 'approve'])
            ->assertConflict()
            ->assertJsonPath('code', 'CLAIM_STATE_INVALID');

        // Pemilik yang sudah aktif dapat login dan melihat datanya sendiri.
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->username,
            'password' => 'KlaimAman123!',
        ])->assertOk()
            ->assertJsonPath('data.user.householdId', (int) $household->getKey())
            ->assertJsonPath('data.user.mustChangePassword', false)
            ->assertJsonPath('data.user.roles.0.code', Role::CODE_WARGA);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.householdId', (int) $household->getKey());
    }

    public function test_duplicate_pending_claims_are_blocked_and_rolled_back_by_unique_locks(): void
    {
        $context = $this->makeRegionContext();
        $household = $this->makeHousehold($context['rwA'], $context['rtA1'], self::KK_EXISTING);
        $this->makeResident($context['rwA'], $household, self::NIK_EXISTING, 'Kepala Keluarga');

        $firstPayload = $this->registrationPayload($context['rtA1'], self::KK_EXISTING, self::NIK_EXISTING);
        $this->postJson('/api/v1/auth/register', $firstPayload)->assertCreated();

        $firstUser = User::query()->where('username', $firstPayload['username'])->firstOrFail();
        $firstClaim = KkClaim::query()->where('user_id', $firstUser->getKey())->firstOrFail();

        $secondPayload = $this->registrationPayload($context['rtA1'], self::KK_EXISTING, self::NIK_EXISTING);
        $this->postJson('/api/v1/auth/register', $secondPayload)
            ->assertConflict()
            ->assertJsonPath('code', 'KK_CLAIM_CONFLICT');

        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, KkClaim::query()->count());
        $this->assertFalse(User::query()->where('username', $secondPayload['username'])->exists());

        // Unique constraint database sebagai pertahanan terakhir.
        try {
            KkClaim::create([
                'user_id' => $firstUser->getKey(),
                'claim_type' => KkClaim::TYPE_EXISTING,
                'requested_household_id' => $household->getKey(),
                'active_household_id' => $household->getKey(),
                'requested_rt_id' => $context['rtA1']->getKey(),
                'claimant_name' => 'Duplikat',
                'status' => KkClaim::STATUS_PENDING,
            ]);
            $this->fail('Unique active_household_id seharusnya menolak klaim ganda.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }

        // Klaim new_household mengunci HMAC KK pada active_claim_hmac.
        $kkNew = '3202020202020001';
        $nikNew = '3202020202020002';
        $newPayload = $this->registrationPayload($context['rtA1'], $kkNew, $nikNew, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $newPayload)->assertCreated();

        $this->assertSame(0, Household::query()->where('kk_number_hmac', app(IdentityService::class)->hmac($kkNew))->count());

        $duplicateNew = $this->registrationPayload($context['rtA1'], $kkNew, '3202020202020099', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $duplicateNew)
            ->assertConflict()
            ->assertJsonPath('code', 'KK_CLAIM_CONFLICT');

        $this->assertSame(2, User::query()->count());
        $this->assertSame(2, KkClaim::query()->count());
        $this->assertFalse(User::query()->where('username', $duplicateNew['username'])->exists());

        $newClaim = KkClaim::query()
            ->where('user_id', User::query()->where('username', $newPayload['username'])->value('id'))
            ->firstOrFail();

        try {
            KkClaim::create([
                'user_id' => $firstUser->getKey(),
                'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
                'active_claim_hmac' => $newClaim->active_claim_hmac,
                'requested_rt_id' => $context['rtA1']->getKey(),
                'claimant_name' => 'Duplikat HMAC',
                'status' => KkClaim::STATUS_PENDING,
            ]);
            $this->fail('Unique active_claim_hmac seharusnya menolak klaim ganda.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }

        $this->assertNotNull($firstClaim);
    }

    public function test_claim_rejects_mismatched_identity_and_registration_does_not_leak_existence(): void
    {
        $context = $this->makeRegionContext();
        $household = $this->makeHousehold($context['rwA'], $context['rtA1'], self::KK_EXISTING);
        $this->makeResident($context['rwA'], $household, self::NIK_EXISTING, 'Kepala Keluarga');

        $cases = [
            'wrong_kk' => $this->registrationPayload($context['rtA1'], '3201010101019991', self::NIK_EXISTING),
            'wrong_nik' => $this->registrationPayload($context['rtA1'], self::KK_EXISTING, '3201010101019992'),
            'wrong_rt' => $this->registrationPayload($context['rtA2'], self::KK_EXISTING, self::NIK_EXISTING),
            'wrong_rw' => $this->registrationPayload($context['rtB1'], self::KK_EXISTING, self::NIK_EXISTING),
        ];

        $messages = [];

        foreach ($cases as $name => $payload) {
            $response = $this->postJson('/api/v1/auth/register', $payload)
                ->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors('kk_number');

            $messages[$name] = $response->json('message');
            $this->assertStringNotContainsString(self::KK_EXISTING, json_encode($response->json(), JSON_THROW_ON_ERROR));
            $this->assertStringNotContainsString(self::NIK_EXISTING, json_encode($response->json(), JSON_THROW_ON_ERROR));
        }

        $this->assertCount(1, array_unique(array_values($messages)));
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, KkClaim::query()->count());

        // KK baru yang KK/NIK-nya sudah terdata di RW ditolak secara generik.
        $existingKkPayload = $this->registrationPayload($context['rtA1'], self::KK_EXISTING, '3201010101018881', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $existingKkPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kk_number');

        $existingNikPayload = $this->registrationPayload($context['rtA1'], '3201010101018882', self::NIK_EXISTING, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $existingNikPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kk_number');

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, KkClaim::query()->count());
    }

    public function test_new_household_approval_creates_household_and_head_resident_in_one_transaction(): void
    {
        $context = $this->makeRegionContext();
        $house = $this->makeHouse($context['rtA1'], 'H-KLAIM-01');
        $kkNew = '3203030303030001';
        $nikNew = '3203030303030002';

        $payload = $this->registrationPayload($context['rtA1'], $kkNew, $nikNew, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
            'claimant_name' => 'Siti Aminah',
            'requested_house_id' => $house->getKey(),
            'proposed_address' => 'Jl. Melati No. 1',
        ]);

        $response = $this->postJson('/api/v1/auth/register', $payload)->assertCreated();
        $user = User::query()->where('username', $payload['username'])->firstOrFail();
        $claim = KkClaim::query()->where('user_id', $user->getKey())->firstOrFail();

        $this->assertSame(0, Household::query()->count());
        $this->assertSame(0, Resident::query()->count());
        $this->assertSame((int) $house->getKey(), (int) $claim->requested_house_id);
        $this->assertNull($claim->active_household_id);
        $this->assertNotNull($claim->active_claim_hmac);
        $this->assertSame($claim->requested_kk_hmac, $claim->active_claim_hmac);
        $this->assertSame($response->json('data.claim.maskedKk'), '3203********0001');

        // Revisi/validasi verifikasi: action reject/needs_revision wajib catatan.
        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA1']);

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'reject',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review_notes');

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'needs_revision',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review_notes');

        // Klaim tetap pending dan lock tetap dipegang.
        $this->assertSame(KkClaim::STATUS_PENDING, $claim->fresh()->status);
        $this->assertNotNull($claim->fresh()->active_claim_hmac);

        $review = $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'approve',
                'review_notes' => 'Data sesuai.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_APPROVED)
            ->assertJsonPath('data.approvedHouseholdId', Household::query()->value('id'));

        $household = Household::query()->sole();
        $resident = Resident::query()->sole();

        $this->assertSame((int) $context['rwA']->getKey(), (int) $household->rw_id);
        $this->assertSame((int) $context['rtA1']->getKey(), (int) $household->rt_id);
        $this->assertSame((int) $house->getKey(), (int) $household->house_id);
        $this->assertSame((int) $resident->getKey(), (int) $household->head_resident_id);
        $this->assertSame('active', $household->household_status);
        $this->assertSame('Jl. Melati No. 1', $household->address_override);
        $this->assertSame((int) $context['rwA']->getKey(), (int) $resident->rw_id);
        $this->assertSame((int) $household->getKey(), (int) $resident->household_id);
        $this->assertSame('Siti Aminah', $resident->full_name);
        $this->assertTrue($resident->is_household_head);
        $this->assertSame('Kepala Keluarga', $resident->relationship_to_head);
        $this->assertSame('active', $resident->resident_status);

        $this->assertSame($claim->requested_kk_hmac, $household->kk_number_hmac);
        $this->assertSame($claim->requested_kk_ciphertext, $household->kk_number_ciphertext);
        $this->assertSame($claim->claimant_nik_hmac, $resident->nik_hmac);
        $this->assertSame($claim->claimant_nik_ciphertext, $resident->nik_ciphertext);
        $this->assertStringStartsWith('gcm:v1:1:', (string) $household->kk_number_ciphertext);
        $this->assertStringStartsWith('gcm:v1:1:', (string) $resident->nik_ciphertext);
        $this->assertStringNotContainsString($kkNew, (string) $household->kk_number_ciphertext);
        $this->assertStringNotContainsString($nikNew, (string) $resident->nik_ciphertext);

        $user->refresh();
        $claim->refresh();
        $this->assertSame(User::STATUS_ACTIVE, $user->account_status);
        $this->assertSame((int) $household->getKey(), (int) $user->household_id);
        $this->assertTrue($user->hasRole(Role::CODE_WARGA));
        $this->assertSame(KkClaim::STATUS_APPROVED, $claim->status);
        $this->assertSame((int) $household->getKey(), (int) $claim->approved_household_id);
        // Lock KK tetap dipegang setelah approval.
        $this->assertSame($claim->requested_kk_hmac, $claim->active_claim_hmac);
        $this->assertSame((int) $ketuaRt->getKey(), (int) $claim->reviewed_by);
        $this->assertSame($response->json('data.claim.id'), (int) $claim->getKey());
        $this->assertSame('approved', $review->json('data.status'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kk_claim.approved',
            'entity_id' => $claim->getKey(),
            'user_id' => $ketuaRt->getKey(),
        ]);
        $this->assertAuditRowsDoNotContain([
            $kkNew,
            $nikNew,
            (string) $claim->requested_kk_ciphertext,
            (string) $claim->claimant_nik_ciphertext,
        ]);

        // KK/NIK yang sudah menjadi data permanen tidak bisa diklaim lagi.
        $again = $this->registrationPayload($context['rtA1'], $kkNew, '3203030303030099', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $again)->assertUnprocessable();

        $differentKk = $this->registrationPayload($context['rtA1'], '3203030303030099', $nikNew, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $differentKk)->assertUnprocessable();

        $this->assertSame(1, Household::query()->count());
        $this->assertSame(1, Resident::query()->count());
        $this->assertSame(2, User::query()->count());
        $this->assertSame(1, User::query()->whereNotNull('household_id')->count());
    }

    public function test_new_household_rejects_house_outside_requested_rt(): void
    {
        $context = $this->makeRegionContext();
        $houseInOtherRt = $this->makeHouse($context['rtA2'], 'H-LUAR-RT');

        $payload = $this->registrationPayload($context['rtA1'], '3204040404040001', '3204040404040002', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
            'requested_house_id' => $houseInOtherRt->getKey(),
        ]);

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('requested_house_id');

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, KkClaim::query()->count());
    }

    public function test_needs_revision_retains_lock_owner_revises_then_withdraw_releases_lock(): void
    {
        $context = $this->makeRegionContext();
        $kkFirst = '3205050505050001';
        $nikFirst = '3205050505050002';
        $payload = $this->registrationPayload($context['rtA1'], $kkFirst, $nikFirst, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $payload)->assertCreated();

        $owner = User::query()->where('username', $payload['username'])->firstOrFail();
        $claim = KkClaim::query()->where('user_id', $owner->getKey())->firstOrFail();
        $originalLock = $claim->active_claim_hmac;

        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA1']);

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'needs_revision',
                'review_notes' => 'Mohon perbaiki ejaan nama dan NIK.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_NEEDS_REVISION)
            ->assertJsonPath('data.reviewNotes', 'Mohon perbaiki ejaan nama dan NIK.');

        $claim->refresh();
        $this->assertSame($originalLock, $claim->active_claim_hmac);
        $this->assertSame((int) $ketuaRt->getKey(), (int) $claim->reviewed_by);

        // Lock tetap dipegang selama needs_revision: klaim ganda tetap ditolak.
        $duplicatePayload = $this->registrationPayload($context['rtA1'], $kkFirst, '3205050505050099', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $duplicatePayload)->assertConflict();

        // Pemilik perlu akun aktif untuk dapat mengakses portal (sesuai gate login).
        $owner->forceFill(['account_status' => User::STATUS_ACTIVE])->save();
        $owner = $owner->refresh();

        $otherActiveUser = $this->makeUser();
        $this->actingAsUser($otherActiveUser)
            ->patchJson("/api/v1/kk-claims/{$claim->getKey()}", [
                'kk_number' => $kkFirst,
                'claimant_nik' => $nikFirst,
                'claimant_name' => 'Tidak Berhak',
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $kkSecond = '3205050505050011';
        $nikSecond = '3205050505050012';
        $revise = $this->actingAsUser($owner)
            ->patchJson("/api/v1/kk-claims/{$claim->getKey()}", [
                'kk_number' => $kkSecond,
                'claimant_nik' => $nikSecond,
                'claimant_name' => 'Nama Diperbaiki',
                'proposed_address' => 'Alamat Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_PENDING)
            ->assertJsonPath('data.claimantName', 'Nama Diperbaiki')
            ->assertJsonPath('data.maskedKk', '3205********0011')
            ->assertJsonPath('data.maskedNik', '3205********0012');

        $claim->refresh();
        $identity = app(IdentityService::class);
        $this->assertSame(KkClaim::STATUS_PENDING, $claim->status);
        $this->assertSame($identity->hmac($kkSecond), $claim->active_claim_hmac);
        $this->assertNull($claim->active_household_id);
        $this->assertSame($identity->hmac($kkSecond), $claim->requested_kk_hmac);
        $this->assertSame($identity->hmac($nikSecond), $claim->claimant_nik_hmac);
        $this->assertNotSame($originalLock, $claim->active_claim_hmac);
        $this->assertNull($claim->review_notes);
        $this->assertNull($claim->reviewed_by);
        $this->assertNull($claim->reviewed_at);
        $this->assertSame('Nama Diperbaiki', $revise->json('data.claimantName'));

        // Lock lama dilepas: KK lama dapat didaftarkan kembali.
        $reuseOld = $this->registrationPayload($context['rtA1'], $kkFirst, '3205050505050098', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $reuseOld)->assertCreated();

        // Revisi hanya saat needs_revision.
        $this->actingAsUser($owner)
            ->patchJson("/api/v1/kk-claims/{$claim->getKey()}", [
                'kk_number' => $kkSecond,
                'claimant_nik' => $nikSecond,
                'claimant_name' => 'Lagi',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'CLAIM_STATE_INVALID');

        // Penarikan oleh non-pemilik ditolak; pemilik menarik klaim.
        $this->actingAsUser($otherActiveUser)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/withdraw")
            ->assertForbidden();

        $this->actingAsUser($owner)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/withdraw")
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_WITHDRAWN);

        $claim->refresh();
        $this->assertSame(KkClaim::STATUS_WITHDRAWN, $claim->status);
        $this->assertNull($claim->active_claim_hmac);
        $this->assertNull($claim->active_household_id);

        // Lock dilepas: KK yang ditarik dapat didaftarkan ulang.
        $reuseWithdrawn = $this->registrationPayload($context['rtA1'], $kkSecond, $nikSecond, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $reuseWithdrawn)->assertCreated();

        // Withdraw kedua pada klaim yang sudah ditarik ditolak.
        $this->actingAsUser($owner)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/withdraw")
            ->assertConflict()
            ->assertJsonPath('code', 'CLAIM_STATE_INVALID');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kk_claim.revised',
            'entity_id' => $claim->getKey(),
            'user_id' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kk_claim.withdrawn',
            'entity_id' => $claim->getKey(),
            'user_id' => $owner->getKey(),
        ]);
        $this->assertAuditRowsDoNotContain([
            $kkFirst,
            $nikFirst,
            $kkSecond,
            $nikSecond,
            (string) $claim->requested_kk_ciphertext,
            (string) $claim->claimant_nik_ciphertext,
        ]);
    }

    public function test_reject_clears_locks_and_rejected_claim_cannot_be_reviewed_or_withdrawn_again(): void
    {
        $context = $this->makeRegionContext();
        $kk = '3206060606060001';
        $nik = '3206060606060002';
        $payload = $this->registrationPayload($context['rtA1'], $kk, $nik, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $payload)->assertCreated();

        $owner = User::query()->where('username', $payload['username'])->firstOrFail();
        $claim = KkClaim::query()->where('user_id', $owner->getKey())->firstOrFail();

        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA1']);

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'reject',
                'review_notes' => 'Data tidak sesuai.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', KkClaim::STATUS_REJECTED)
            ->assertJsonPath('data.reviewNotes', 'Data tidak sesuai.');

        $claim->refresh();
        $this->assertSame(KkClaim::STATUS_REJECTED, $claim->status);
        $this->assertNull($claim->active_claim_hmac);
        $this->assertNull($claim->active_household_id);
        $this->assertNull($claim->approved_household_id);
        $this->assertNotNull($claim->reviewed_at);

        $owner->forceFill(['account_status' => User::STATUS_ACTIVE])->save();
        $this->actingAsUser($owner->refresh())
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/withdraw")
            ->assertConflict()
            ->assertJsonPath('code', 'CLAIM_STATE_INVALID');

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/kk-claims/{$claim->getKey()}/review", [
                'action' => 'approve',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'CLAIM_STATE_INVALID');

        // Lock dilepas: KK/NIK dapat diklaim ulang dengan akun baru.
        $retry = $this->registrationPayload($context['rtA1'], $kk, $nik, [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $this->postJson('/api/v1/auth/register', $retry)->assertCreated();
        $this->assertSame(2, KkClaim::query()->count());
        $this->assertSame(0, Household::query()->count());
        $this->assertSame(0, Resident::query()->count());
    }

    public function test_claim_visibility_is_limited_to_owner_and_scoped_officers_with_masked_payload(): void
    {
        $context = $this->makeRegionContext();

        $payloadA1 = $this->registrationPayload($context['rtA1'], '3207070707070001', '3207070707070002', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $payloadA2 = $this->registrationPayload($context['rtA2'], '3207070707070003', '3207070707070004', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);
        $payloadB1 = $this->registrationPayload($context['rtB1'], '3207070707070005', '3207070707070006', [
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
        ]);

        $this->postJson('/api/v1/auth/register', $payloadA1)->assertCreated();
        $this->postJson('/api/v1/auth/register', $payloadA2)->assertCreated();
        $this->postJson('/api/v1/auth/register', $payloadB1)->assertCreated();

        $ownerA1 = User::query()->where('username', $payloadA1['username'])->firstOrFail();
        $ownerA2 = User::query()->where('username', $payloadA2['username'])->firstOrFail();
        $ownerB1 = User::query()->where('username', $payloadB1['username'])->firstOrFail();
        $claimA1 = KkClaim::query()->where('user_id', $ownerA1->getKey())->firstOrFail();
        $claimA2 = KkClaim::query()->where('user_id', $ownerA2->getKey())->firstOrFail();
        $claimB1 = KkClaim::query()->where('user_id', $ownerB1->getKey())->firstOrFail();

        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA1']);
        $sekretarisRtA1 = $this->makeUser();
        $this->assignRole($sekretarisRtA1, Role::CODE_SEKRETARIS_RT, $context['rwA'], $context['rtA1']);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $context['rwA']);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $context['rwA']);
        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $context['rwA']);
        $bendaharaRtA1 = $this->makeUser();
        $this->assignRole($bendaharaRtA1, Role::CODE_BENDAHARA_RT, $context['rwA'], $context['rtA1']);
        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $context['rwA'], $context['rtA2']);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $context['rwB']);

        // Ketua RT A1 hanya melihat klaim RT A1.
        $listA1 = $this->actingAsUser($ketuaRtA1)
            ->getJson('/api/v1/kk-claims')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $claimA1->getKey());

        $listA1Body = (string) $listA1->getContent();
        $this->assertStringNotContainsString('3207070707070001', $listA1Body);
        $this->assertStringNotContainsString('3207070707070002', $listA1Body);
        $this->assertStringNotContainsString('requested_kk_ciphertext', $listA1Body);
        $this->assertStringNotContainsString('claimant_nik_hmac', $listA1Body);
        $this->assertStringNotContainsString('active_claim_hmac', $listA1Body);
        $this->assertSame(
            ['approvedHouseholdId', 'claimType', 'claimantName', 'createdAt', 'id', 'maskedKk', 'maskedNik', 'proposedAddress', 'requestedHouseId', 'requestedHouseholdId', 'requestedRtId', 'reviewNotes', 'reviewedAt', 'status', 'updatedAt', 'userId'],
            (function (array $payload): array {
                $keys = array_keys($payload);
                sort($keys);

                return $keys;
            })($listA1->json('data.0')),
        );

        $this->actingAsUser($ketuaRtA1)->getJson("/api/v1/kk-claims/{$claimA2->getKey()}")->assertForbidden();
        $this->actingAsUser($ketuaRtA1)->getJson("/api/v1/kk-claims/{$claimB1->getKey()}")->assertForbidden();

        // Sekretaris RT melihat klaim RT-nya tetapi tidak boleh review.
        $this->actingAsUser($sekretarisRtA1)
            ->getJson("/api/v1/kk-claims/{$claimA1->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.maskedKk', '3207********0001');
        $this->actingAsUser($sekretarisRtA1)
            ->postJson("/api/v1/kk-claims/{$claimA1->getKey()}/review", ['action' => 'approve'])
            ->assertForbidden();

        // Pengurus RW A melihat seluruh RT di RW A, bukan RW B.
        foreach ([$ketuaRwA, $sekretarisRwA] as $rwOfficer) {
            $response = $this->actingAsUser($rwOfficer)
                ->getJson('/api/v1/kk-claims')
                ->assertOk()
                ->assertJsonPath('meta.total', 2);
            $ids = collect($response->json('data'))->pluck('id')->all();
            $this->assertEqualsCanonicalizing([(int) $claimA1->getKey(), (int) $claimA2->getKey()], $ids);

            $this->actingAsUser($rwOfficer)
                ->getJson("/api/v1/kk-claims/{$claimA2->getKey()}")
                ->assertOk()
                ->assertJsonPath('data.id', (int) $claimA2->getKey());
            $this->actingAsUser($rwOfficer)
                ->getJson("/api/v1/kk-claims/{$claimB1->getKey()}")
                ->assertForbidden();
            $this->actingAsUser($rwOfficer)
                ->postJson("/api/v1/kk-claims/{$claimA1->getKey()}/review", ['action' => 'approve'])
                ->assertForbidden();
        }

        // Bendahara tidak melihat klaim RT A1; Ketua RW B hanya melihat klaim RW B.
        foreach ([$bendaharaRwA, $bendaharaRtA1] as $denied) {
            $list = $this->actingAsUser($denied)->getJson('/api/v1/kk-claims')->assertOk();
            $this->assertSame(0, $list->json('meta.total'));
            $this->actingAsUser($denied)->getJson("/api/v1/kk-claims/{$claimA1->getKey()}")->assertForbidden();
        }

        $listB = $this->actingAsUser($ketuaRwB)
            ->getJson('/api/v1/kk-claims')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $claimB1->getKey());
        $this->assertSame((int) $claimB1->getKey(), $listB->json('data.0.id'));
        $this->actingAsUser($ketuaRwB)->getJson("/api/v1/kk-claims/{$claimA1->getKey()}")->assertForbidden();

        // Ketua RT A2 melihat klaim RT A2 saja, bukan klaim RT A1.
        $listA2 = $this->actingAsUser($ketuaRtA2)
            ->getJson('/api/v1/kk-claims')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $claimA2->getKey());
        $this->assertSame((int) $claimA2->getKey(), $listA2->json('data.0.id'));
        $this->actingAsUser($ketuaRtA2)->getJson("/api/v1/kk-claims/{$claimA1->getKey()}")->assertForbidden();

        // Pemilik (setelah aktif) hanya melihat klaimnya sendiri.
        $ownerA1->forceFill(['account_status' => User::STATUS_ACTIVE])->save();
        $ownerList = $this->actingAsUser($ownerA1->refresh())
            ->getJson('/api/v1/kk-claims')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $claimA1->getKey());
        $this->actingAsUser($ownerA1->refresh())->getJson("/api/v1/kk-claims/{$claimA2->getKey()}")->assertForbidden();
        $this->assertNotNull($ownerList);

        // Filter status & pagination.
        $this->actingAsUser($ketuaRtA1)
            ->getJson('/api/v1/kk-claims?status=pending&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 1);
        $this->actingAsUser($ketuaRtA1)
            ->getJson('/api/v1/kk-claims?status=approved')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    /**
     * @return array{rwA: Rw, rtA1: Rt, rtA2: Rt, rwB: Rw, rtB1: Rt}
     */
    private function makeRegionContext(): array
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        return compact('rwA', 'rtA1', 'rtA2', 'rwB', 'rtB1');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationPayload(
        Rt $rt,
        string $kkNumber,
        string $nik,
        array $overrides = [],
    ): array {
        $suffix = Str::lower(Str::random(10));

        return array_merge([
            'username' => 'klaim.'.$suffix,
            'password' => 'KlaimAman123!',
            'password_confirmation' => 'KlaimAman123!',
            'claim_type' => KkClaim::TYPE_EXISTING,
            'kk_number' => $kkNumber,
            'claimant_nik' => $nik,
            'claimant_name' => 'Pemohon Klaim',
            'requested_rt_id' => $rt->getKey(),
        ], $overrides);
    }

    /**
     * @param  list<string>  $needles
     */
    private function assertAuditRowsDoNotContain(array $needles): void
    {
        $rows = DB::table('audit_logs')->get();
        $serialized = json_encode($rows, JSON_THROW_ON_ERROR);

        foreach ($needles as $needle) {
            if ($needle === '') {
                continue;
            }

            $this->assertStringNotContainsString($needle, $serialized);
        }

        $this->assertGreaterThan(0, AuditLog::query()->count());
    }
}

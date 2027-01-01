<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/**
 * Fixture bersama Phase 1D: wilayah, rumah, KK, warga, peristiwa, dan aktor
 * untuk seluruh peran MVP pada dua RW terpisah.
 */
trait Phase1DFixtures
{
    protected function uniqueDigits(int $length = 16): string
    {
        $value = '';

        for ($i = 0; $i < $length; $i++) {
            $value .= (string) random_int(0, 9);
        }

        if (str_starts_with($value, '0')) {
            $value = '1'.substr($value, 1);
        }

        return $value;
    }

    protected function makeHouseholdWithHead(
        Rw $rw,
        Rt $rt,
        ?House $house = null,
        string $headName = 'Kepala Keluarga',
        array $householdOverrides = [],
    ): array {
        $kkNumber = $this->uniqueDigits(16);
        $nik = $this->uniqueDigits(16);

        $household = $this->makeHousehold($rw, $rt, $kkNumber, array_merge(
            $house === null ? [] : ['house_id' => $house->getKey()],
            $householdOverrides,
        ));

        $head = $this->makeResident($rw, $household, $nik, $headName, [
            'gender' => 'L',
            'is_household_head' => true,
        ]);

        $household->forceFill(['head_resident_id' => $head->getKey()])->save();
        $household->refresh();

        return [
            'household' => $household,
            'head' => $head,
            'kk_number' => $kkNumber,
            'head_nik' => $nik,
        ];
    }

    protected function makeResidentEvent(
        Resident $resident,
        User $recorder,
        string $type = 'move_in',
        array $overrides = [],
    ): ResidentEvent {
        return ResidentEvent::create(array_merge([
            'resident_id' => $resident->getKey(),
            'event_type' => $type,
            'event_date' => now()->subDay()->toDateString(),
            'origin_address' => $type === 'move_in' ? 'Alamat asal' : null,
            'destination_address' => $type === 'move_out' ? 'Alamat tujuan' : null,
            'recorded_by' => $recorder->getKey(),
        ], $overrides))->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    protected function makePhase1DContext(): array
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $houseA1 = $this->makeHouse($rtA1, 'A-01', ['street_name' => 'Jalan Melati']);
        $houseA2 = $this->makeHouse($rtA2, 'B-01', ['street_name' => 'Jalan Mawar']);
        $houseB1 = $this->makeHouse($rtB1, 'C-01');

        $a1 = $this->makeHouseholdWithHead($rwA, $rtA1, $houseA1, 'Kepala A1');
        /** @var Household $householdA1 */
        $householdA1 = $a1['household'];
        /** @var Resident $headA1 */
        $headA1 = $a1['head'];

        $a2 = $this->makeHouseholdWithHead($rwA, $rtA2, $houseA2, 'Kepala A2');
        /** @var Household $householdA2 */
        $householdA2 = $a2['household'];
        /** @var Resident $headA2 */
        $headA2 = $a2['head'];

        $b1 = $this->makeHouseholdWithHead($rwB, $rtB1, $houseB1, 'Kepala B1');
        /** @var Household $householdB1 */
        $householdB1 = $b1['household'];
        /** @var Resident $headB1 */
        $headB1 = $b1['head'];

        $memberA1 = $this->makeResident($rwA, $householdA1, $this->uniqueDigits(16), 'Anggota A1', [
            'gender' => 'P',
            'relationship_to_head' => 'istri',
        ]);

        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $rwA);

        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $sekretarisRtA1 = $this->makeUser();
        $this->assignRole($sekretarisRtA1, Role::CODE_SEKRETARIS_RT, $rwA, $rtA1);
        $bendaharaRtA1 = $this->makeUser();
        $this->assignRole($bendaharaRtA1, Role::CODE_BENDAHARA_RT, $rwA, $rtA1);

        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $rwA, $rtA2);
        $sekretarisRtA2 = $this->makeUser();
        $this->assignRole($sekretarisRtA2, Role::CODE_SEKRETARIS_RT, $rwA, $rtA2);
        $bendaharaRtA2 = $this->makeUser();
        $this->assignRole($bendaharaRtA2, Role::CODE_BENDAHARA_RT, $rwA, $rtA2);

        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRtB1 = $this->makeUser();
        $this->assignRole($ketuaRtB1, Role::CODE_KETUA_RT, $rwB, $rtB1);

        $ownerA1 = $this->makeHouseholdUser($rwA, $rtA1, $householdA1);
        $otherWargaA1 = $this->makeHouseholdUser($rwA, $rtA1, null, [
            'username' => 'warga-lain-'.strtolower($this->uniqueDigits(6)),
        ]);

        return [
            'rwA' => $rwA,
            'rtA1' => $rtA1,
            'rtA2' => $rtA2,
            'rwB' => $rwB,
            'rtB1' => $rtB1,
            'houseA1' => $houseA1,
            'houseA2' => $houseA2,
            'houseB1' => $houseB1,
            'householdA1' => $householdA1,
            'householdA2' => $householdA2,
            'householdB1' => $householdB1,
            'headA1' => $headA1,
            'headA2' => $headA2,
            'headB1' => $headB1,
            'memberA1' => $memberA1,
            'kkA1' => $a1['kk_number'],
            'kkA2' => $a2['kk_number'],
            'kkB1' => $b1['kk_number'],
            'headNikA1' => $a1['head_nik'],
            'headNikA2' => $a2['head_nik'],
            'ketuaRwA' => $ketuaRwA,
            'sekretarisRwA' => $sekretarisRwA,
            'bendaharaRwA' => $bendaharaRwA,
            'ketuaRtA1' => $ketuaRtA1,
            'sekretarisRtA1' => $sekretarisRtA1,
            'bendaharaRtA1' => $bendaharaRtA1,
            'ketuaRtA2' => $ketuaRtA2,
            'sekretarisRtA2' => $sekretarisRtA2,
            'bendaharaRtA2' => $bendaharaRtA2,
            'ketuaRwB' => $ketuaRwB,
            'ketuaRtB1' => $ketuaRtB1,
            'ownerA1' => $ownerA1,
            'otherWargaA1' => $otherWargaA1,
        ];
    }

    /**
     * Buat file XLSX minimal yang dapat dibaca parser DOM/ZipArchive.
     *
     * @param  list<list<string|int|float|null>>  $rows
     */
    protected function makeXlsxUpload(string $filename, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'phase1d_xlsx_');

        if ($path === false) {
            throw new \RuntimeException('Tidak dapat membuat file sementara XLSX.');
        }

        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $rels = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $sheetRows = '';

        foreach ($rows as $rowIndex => $cells) {
            $r = $rowIndex + 1;
            $sheetRows .= '<row r="'.$r.'">';

            foreach ($cells as $colIndex => $value) {
                if ($value === null) {
                    continue;
                }

                $col = '';

                for ($n = $colIndex + 1; $n > 0; $n = intdiv($n - 1, 26)) {
                    $col = chr(65 + (($n - 1) % 26)).$col;
                }

                $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetRows .= '<c r="'.$col.$r.'" t="inlineStr"><is><t>'.$text.'</t></is></c>';
            }

            $sheetRows .= '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$sheetRows.'</sheetData></worksheet>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'</Types>');
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return new UploadedFile(
            $path,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function postMultipart(string $uri, array $data): TestResponse
    {
        return $this->post($uri, $data, ['Accept' => 'application/json']);
    }

    /**
     * Pastikan ID tidak muncul pada data list (bukan sekadar nested object).
     *
     * @param  list<int>  $ids
     */
    protected function assertDataMissingIds(TestResponse $response, array $ids): void
    {
        $actual = collect($response->json('data'))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($ids as $id) {
            $this->assertNotContains((int) $id, $actual);
        }
    }

    /**
     * @param  list<int>  $ids
     */
    protected function assertDataHasIds(TestResponse $response, array $ids): void
    {
        $actual = collect($response->json('data'))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($ids as $id) {
            $this->assertContains((int) $id, $actual);
        }
    }
}

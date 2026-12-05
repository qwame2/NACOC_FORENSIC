<?php

namespace Tests\Feature;

use App\Models\CaseSuspect;
use App\Models\Exhibit;
use App\Models\LaboratoryExaminationResult;
use App\Models\MultipleSuspectCase;
use App\Models\SingleSuspectCase;
use App\Models\StaffAccount;
use App\Models\SuspectPreliminaryReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SuspectPreliminaryReportPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function lab_head_and_staff_sidebars_include_suspect_preliminary_report_button(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $staff = StaffAccount::create([
            'fullname' => 'Lab Staff Officer',
            'username' => 'labstaff_prelim_' . uniqid(),
            'service_id' => 'NACOC-LAB-' . rand(100, 999),
            'email' => 'labstaff_prelim_' . uniqid() . '@nacoc.gov.gh',
            'password' => bcrypt('password'),
            'unit' => 'Lab Analysis',
            'is_approved' => true,
            'is_staff' => true,
            'is_head' => false,
        ]);

        $digitalHead = User::factory()->create([
            'unit' => 'Digital Forensics',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $this->actingAs($head)->get('/Lab_Analysis/create')
            ->assertStatus(200)
            ->assertSee('Suspect Preliminary Report')
            ->assertSee('/Lab_Analysis/preliminary-report');

        $this->actingAs($staff)->get('/Lab_Analysis/staff/create')
            ->assertStatus(200)
            ->assertSee('Suspect Preliminary Report')
            ->assertSee('/Lab_Analysis/staff/preliminary-report');

        $this->actingAs($digitalHead)->get('/Digital_Forensics/create')
            ->assertStatus(200)
            ->assertDontSee('Suspect Preliminary Report');
    }

    #[Test]
    public function suspect_preliminary_report_page_displays_all_preliminary_reports_associated_with_suspects(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $staff = StaffAccount::create([
            'fullname' => 'Lab Staff Analyst',
            'username' => 'labstaff_view_' . uniqid(),
            'service_id' => 'NACOC-LAB-' . rand(100, 999),
            'email' => 'labstaff_view_' . uniqid() . '@nacoc.gov.gh',
            'password' => bcrypt('password'),
            'unit' => 'Lab Analysis',
            'is_approved' => true,
            'is_staff' => true,
            'is_head' => false,
        ]);

        // 1. Single suspect case with case-level SuspectPreliminaryReport (case_suspect_id = null) + Lab Exam
        $singleCase = SingleSuspectCase::create([
            'case_number' => 'NCC-2026-8101',
            'laboratory_number' => 'Lab No. 3101/FS11/2026',
            'title' => 'Republic vs Kofi Annan',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Kofi Annan',
            'nationality' => 'Ghanaian',
            'exhibit_category' => 'Drugs',
            'status' => 'Approved',
            'case_status' => 'Under Investigation',
            'priority' => 'HIGH',
            'user_id' => $head->id,
        ]);

        $singleSuspect = CaseSuspect::create([
            'single_suspect_case_id' => $singleCase->id,
            'suspect_number' => 1,
            'role' => 'Primary Suspect',
            'suspect_name' => 'Kofi Annan',
            'nationality' => 'Ghanaian',
        ]);

        $singleExhibit = Exhibit::create([
            'case_type' => 'SINGLE',
            'single_suspect_case_id' => $singleCase->id,
            'case_suspect_id' => $singleSuspect->id,
            'associated_person' => 'Kofi Annan',
            'exhibit_category' => 'Drugs',
            'commodity_name' => 'Cocaine Powder',
            'seizure_quantity' => 2,
            'seizure_unit' => 'Parcels',
        ]);

        LaboratoryExaminationResult::create([
            'case_type' => 'SINGLE',
            'single_suspect_case_id' => $singleCase->id,
            'suspect_id' => $singleSuspect->id,
            'exhibit_id' => $singleExhibit->id,
            'laboratory_number' => 'Lab No. 3101/FS11/2026',
            'exam_reference' => 'NLA-FM-T8101-F',
            'presumptive_result' => 'YES',
            'detected_substances' => ['Cocaine'],
            'date_started' => '2026-11-28',
            'has_saved' => true,
        ]);

        SuspectPreliminaryReport::create([
            'single_suspect_case_id' => $singleCase->id,
            'case_suspect_id' => null,
            'lab_number' => 'Lab No. 3101/FS11/2026',
            'case_number' => 'NCC-2026-8101',
            'original_filename' => 'Preliminary_Report_NLA-FM-T8101-F.pdf',
            'stored_filename' => 'preliminary_report_8101.pdf',
            'file_path' => 'Lab_Analysis/preliminary-report-pdf/NCC-2026-8101',
            'file_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'file_size' => 0,
            'notes' => 'Preliminary Exhibit Analysis Report (NLA-FM-T8101-F)',
            'status' => 'active',
        ]);

        // 2. Multi-suspect case where only Suspect A has a drug exhibit
        $multiCase = MultipleSuspectCase::create([
            'case_number' => 'NCC-2026-8102',
            'laboratory_number' => 'Lab No. 3102/FS11/2026',
            'title' => 'Republic vs Ama Mensah, Yaw Boateng',
            'unit_name' => 'Lab Analysis',
            'status' => 'Approved',
            'case_status' => 'Under Investigation',
            'priority' => 'HIGH',
            'user_id' => $head->id,
        ]);

        $multiDrugSuspect = CaseSuspect::create([
            'multiple_suspect_case_id' => $multiCase->id,
            'suspect_number' => 1,
            'role' => 'Primary Suspect',
            'suspect_name' => 'Ama Mensah',
            'nationality' => 'Ghanaian',
        ]);

        $multiNonDrugSuspect = CaseSuspect::create([
            'multiple_suspect_case_id' => $multiCase->id,
            'suspect_number' => 2,
            'role' => 'Associate Suspect',
            'suspect_name' => 'Yaw Boateng',
            'nationality' => 'Ghanaian',
        ]);

        Exhibit::create([
            'case_type' => 'MULTIPLE',
            'multiple_suspect_case_id' => $multiCase->id,
            'case_suspect_id' => $multiDrugSuspect->id,
            'associated_person' => 'Ama Mensah',
            'exhibit_category' => 'Drugs',
            'commodity_name' => 'Heroin Pellets',
            'seizure_quantity' => 5,
            'seizure_unit' => 'Pellets',
        ]);

        Exhibit::create([
            'case_type' => 'MULTIPLE',
            'multiple_suspect_case_id' => $multiCase->id,
            'case_suspect_id' => $multiNonDrugSuspect->id,
            'associated_person' => 'Yaw Boateng',
            'exhibit_category' => 'Electronic Devices',
            'commodity_name' => 'Samsung Phone',
            'seizure_quantity' => 1,
            'seizure_unit' => 'Unit',
        ]);

        SuspectPreliminaryReport::create([
            'multiple_suspect_case_id' => $multiCase->id,
            'case_suspect_id' => null,
            'lab_number' => 'Lab No. 3102/FS11/2026',
            'case_number' => 'NCC-2026-8102',
            'original_filename' => 'Preliminary_Report_NLA-FM-T8102-F.pdf',
            'stored_filename' => 'preliminary_report_8102.pdf',
            'file_path' => 'Lab_Analysis/preliminary-report-pdf/NCC-2026-8102',
            'file_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'file_size' => 0,
            'notes' => 'Preliminary Exhibit Analysis Report (NLA-FM-T8102-F)',
            'status' => 'active',
        ]);

        // 3. No-suspect / Unnamed Suspect report must NOT appear as a suspect entry
        $noSuspectCase = SingleSuspectCase::create([
            'case_number' => 'NCC-2026-8103',
            'laboratory_number' => 'Lab No. 3103/FS11/2026',
            'title' => 'Unclaimed Parcel Case',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Unnamed Suspect',
            'exhibit_category' => 'Drugs',
            'status' => 'Approved',
            'case_status' => 'Under Investigation',
            'priority' => 'LOW',
            'user_id' => $head->id,
        ]);

        $noSuspectRow = CaseSuspect::create([
            'single_suspect_case_id' => $noSuspectCase->id,
            'suspect_number' => 1,
            'role' => 'Primary Suspect',
            'suspect_name' => 'Unnamed Suspect',
        ]);

        SuspectPreliminaryReport::create([
            'single_suspect_case_id' => $noSuspectCase->id,
            'case_suspect_id' => $noSuspectRow->id,
            'lab_number' => 'Lab No. 3103/FS11/2026',
            'case_number' => 'NCC-2026-8103',
            'original_filename' => 'Preliminary_Report_NLA-FM-T8103-F.pdf',
            'stored_filename' => 'preliminary_report_8103.pdf',
            'file_path' => 'Lab_Analysis/preliminary-report-pdf/NCC-2026-8103',
            'file_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'file_size' => 0,
            'notes' => 'Preliminary Exhibit Analysis Report (NLA-FM-T8103-F)',
            'status' => 'active',
        ]);

        // Head view assertions
        $headResp = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report');
        $headResp->assertStatus(200)
            ->assertSee('Suspect Preliminary Report')
            ->assertSee('Kofi Annan')
            ->assertSee('NCC-2026-8101')
            ->assertSee('Lab No. 3101/FS11/2026')
            ->assertSee('NACOC/FSD/LAU/8101/2026')
            ->assertDontSee('NLA-FM-T8101-F')
            ->assertSee('Cocaine Powder')
            ->assertSee('Positive')
            ->assertSee('Ama Mensah')
            ->assertSee('NCC-2026-8102')
            ->assertSee('NACOC/FSD/LAU/8102/2026')
            ->assertDontSee('NLA-FM-T8102-F')
            ->assertSee('Heroin Pellets')
            ->assertSee('/Lab_Analysis/preliminary-report-pdf/NCC-2026-8101')
            ->assertSee('/Lab_Analysis/preliminary-report-pdf/NCC-2026-8102')
            ->assertSee('/Lab_Analysis/cases/NCC-2026-8101/review')
            ->assertSee('View Case')
            ->assertSee('28-11-2026')
            ->assertDontSee('2026-11-28')
            ->assertDontSee('View Docket')
            ->assertDontSee('Yaw Boateng')
            ->assertDontSee('Unnamed Suspect')
            ->assertDontSee('NCC-2026-8103');

        // Staff view assertions (uses staff sidebar + staff review URL)
        $staffResp = $this->actingAs($staff)->get('/Lab_Analysis/staff/preliminary-report');
        $staffResp->assertStatus(200)
            ->assertSee('Kofi Annan')
            ->assertSee('Ama Mensah')
            ->assertSee('/Lab_Analysis/staff/cases/NCC-2026-8101/review')
            ->assertSee('View Case')
            ->assertSee('28-11-2026')
            ->assertDontSee('View Docket')
            ->assertDontSee('Yaw Boateng');

        // Search filter assertions (including dd-mm-yyyy displayed date)
        $searchResp = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report?search=Heroin');
        $searchResp->assertStatus(200)
            ->assertSee('Ama Mensah')
            ->assertDontSee('Kofi Annan');

        $dateSearchResp = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report?search=28-11-2026');
        $dateSearchResp->assertStatus(200)
            ->assertSee('Kofi Annan');

        // Date filter assertions
        $dateResp = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report?from=2026-11-28&to=2026-11-28');
        $dateResp->assertStatus(200)
            ->assertSee('Kofi Annan')
            ->assertSee('28-11-2026');
    }

    #[Test]
    public function preliminary_report_table_supports_pagination_and_query_string(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $case = SingleSuspectCase::create([
                'case_number' => "NCC-2026-PRL-{$i}",
                'laboratory_number' => "Lab No. 410{$i}/FS11/2026",
                'title' => "Prelim Case {$i}",
                'unit_name' => 'Lab Analysis',
                'suspect_name' => "Prelim Suspect {$i}",
                'exhibit_category' => 'Drugs',
                'status' => 'Approved',
                'user_id' => $head->id,
            ]);

            $suspect = CaseSuspect::create([
                'single_suspect_case_id' => $case->id,
                'suspect_number' => 1,
                'role' => 'Primary Suspect',
                'suspect_name' => "Prelim Suspect {$i}",
            ]);

            SuspectPreliminaryReport::create([
                'single_suspect_case_id' => $case->id,
                'case_suspect_id' => $suspect->id,
                'lab_number' => $case->laboratory_number,
                'case_number' => $case->case_number,
                'original_filename' => "Preliminary_Report_NLA-FM-T410{$i}-F.pdf",
                'stored_filename' => "prelim_410{$i}.pdf",
                'file_path' => "Lab_Analysis/preliminary-report-pdf/{$case->case_number}",
                'file_type' => 'application/pdf',
                'file_extension' => 'pdf',
                'file_size' => 0,
                'notes' => "Preliminary Exhibit Analysis Report (NLA-FM-T410{$i}-F)",
                'status' => 'active',
            ]);
        }

        $page1 = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report?page=1&per_page=2&search=Prelim');
        $page1->assertStatus(200)
            ->assertSee('Showing')
            ->assertSee('results')
            ->assertSee('per_page=2', false)
            ->assertSee('search=Prelim', false)
            ->assertSee('View Case')
            ->assertDontSee('View Docket');

        $ajaxRes = $this->actingAs($head)->get('/Lab_Analysis/preliminary-report?search=Prelim+Suspect+3', [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $ajaxRes->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('stats.total', 1);
        $this->assertStringContainsString('Prelim Suspect 3', $ajaxRes->json('html'));
        $this->assertStringNotContainsString('Prelim Suspect 1', $ajaxRes->json('html'));
    }
}


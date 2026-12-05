<?php

namespace Tests\Feature;

use App\Models\MultipleSuspectCase;
use App\Models\SingleSuspectCase;
use App\Models\StaffAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SuspectExpellingReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function lab_sidebars_and_create_pages_include_expelling_report_and_inputs(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $staff = StaffAccount::create([
            'fullname' => 'Lab Staff Officer',
            'username' => 'labstaff_' . uniqid(),
            'service_id' => 'NACOC-LAB-' . rand(100, 999),
            'email' => 'labstaff_' . uniqid() . '@nacoc.gov.gh',
            'password' => bcrypt('password'),
            'unit' => 'Lab Analysis',
            'is_approved' => true,
            'is_staff' => true,
            'is_head' => false,
        ]);

        $headCreate = $this->actingAs($head)->get('/Lab_Analysis/create');
        $headCreate->assertStatus(200)
            ->assertSee('Suspect Expelling Report')
            ->assertSee('/Lab_Analysis/expelling-report')
            ->assertSee('Passport Number')
            ->assertSee('Flight Number')
            ->assertSee('Airline')
            ->assertSee('Destination')
            ->assertSee('Substance Expelled');

        $staffCreate = $this->actingAs($staff)->get('/Lab_Analysis/staff/create');
        $staffCreate->assertStatus(200)
            ->assertSee('Suspect Expelling Report')
            ->assertSee('/Lab_Analysis/staff/expelling-report')
            ->assertSee('Passport Number')
            ->assertSee('Flight Number')
            ->assertSee('Airline')
            ->assertSee('Destination')
            ->assertSee('Substance Expelled');
    }

    #[Test]
    public function storing_case_persists_expelling_fields_and_report_renders_them(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $resp = $this->actingAs($head)->postJson('/cases', [
            'title' => 'Kotoka Airport Ingestion Case',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Kwame Mensah',
            'passport_number' => 'G9988776',
            'flight_number' => 'BA 078',
            'airline' => 'British Airways',
            'destination' => 'London Heathrow (LHR)',
            'substance_expelled' => '38 Pellets Cocaine',
            'raid_location' => 'Kotoka International Airport',
            'arrest_date' => '2026-11-27',
            'arrest_time' => '14:30',
            'holding_facility' => 'NACOC Airport Holding Cell',
        ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true);

        $expellingUrl = $resp->json('expelling_report.url');
        $this->assertNotEmpty($expellingUrl);
        $this->assertStringContainsString('/Lab_Analysis/expelling-report/', $expellingUrl);

        $this->assertDatabaseHas('single_suspect_cases', [
            'suspect_name' => 'Kwame Mensah',
            'passport_number' => 'G9988776',
            'flight_number' => 'BA 078',
            'airline' => 'British Airways',
            'destination' => 'London Heathrow (LHR)',
            'substance_expelled' => '38 Pellets Cocaine',
        ]);

        $this->assertDatabaseHas('suspect_expelling_reports', [
            'suspect_name' => 'Kwame Mensah',
            'passport_number' => 'G9988776',
            'flight_number' => 'BA 078',
            'airline' => 'British Airways',
            'destination' => 'London Heathrow (LHR)',
            'substance_expelled' => '38 Pellets Cocaine',
            'status' => 'Generated',
        ]);

        $reportResp = $this->actingAs($head)->get('/Lab_Analysis/expelling-report');
        $reportResp->assertStatus(200)
            ->assertSee('Blank Form (PDF)')
            ->assertSee('/Lab_Analysis/expelling-report/blank-pdf')
            ->assertSee('Kwame Mensah')
            ->assertSee('G9988776')
            ->assertSee('BA 078')
            ->assertSee('British Airways')
            ->assertSee('London Heathrow (LHR)')
            ->assertSee('38 Pellets Cocaine')
            ->assertSee('27-11-2026')
            ->assertDontSee('2026-11-27')
            ->assertSee('View Case')
            ->assertDontSee('View Docket');

        $blankResp = $this->actingAs($head)->get('/Lab_Analysis/expelling-report/blank-pdf');
        $blankResp->assertStatus(200)
            ->assertSee('SUSPECT EXPELLING REPORT')
            ->assertSee('Name of Suspect:')
            ->assertSee('SIGNATURE OF')
            ->assertDontSee('Case Reference:');

        $pdfResp = $this->actingAs($head)->get($expellingUrl);
        $pdfResp->assertStatus(200)
            ->assertSee('NARCOTICS CONTROL COMMISSION (NACOC)')
            ->assertSee('FORENSICS DEPARTMENT')
            ->assertSee('LABORATORY ANALYSIS UNIT')
            ->assertSee('SUSPECT EXPELLING REPORT')
            ->assertSee('NACOC Watermark')
            ->assertSee('Kwame Mensah')
            ->assertSee('G9988776')
            ->assertSee('BA 078')
            ->assertSee('British Airways')
            ->assertSee('London Heathrow (LHR)')
            ->assertSee('38 Pellets Cocaine')
            ->assertSee('PELLETS')
            ->assertSee('SIGNATURE OF')
            ->assertSee('Nationality:')
            ->assertSee('Time of Arrest:')
            ->assertSee('2:30 PM')
            ->assertSee('27-11-2026')
            ->assertDontSee('2026-11-27')
            ->assertSee('Place of Arrest:')
            ->assertSee('Arresting Officer(s):')
            ->assertSee('NAME OF SUPERVISING')
            ->assertSee('SUBMITTED BY')
            ->assertSee('APPROVED BY')
            ->assertSee('AUTHORIZED BY')
            ->assertSee('Rank/Designation');

        $caseNumber = SingleSuspectCase::where('suspect_name', 'Kwame Mensah')->value('case_number');
        $this->assertNotEmpty($caseNumber);
        $singleCase = SingleSuspectCase::where('case_number', $caseNumber)->firstOrFail();
        \App\Models\SuspectExpellingReport::create([
            'case_number'            => $caseNumber,
            'single_suspect_case_id' => $singleCase->id,
            'case_suspect_id'        => null,
            'suspect_name'           => 'Kwame Mensah',
            'passport_number'        => 'G9988776',
            'status'                 => 'Generated',
            'generated_at'           => now()->subMinute(),
        ]);

        $reviewResp = $this->actingAs($head)->get('/cases/' . urlencode($caseNumber) . '/review?from=Lab_Analysis');
        $reviewResp->assertStatus(200)
            ->assertSee('Attached Report Files')
            ->assertSee('Suspect Expelling Report (Kwame Mensah).pdf')
            ->assertSee('/Lab_Analysis/expelling-report/' . urlencode($caseNumber) . '/pdf')
            ->assertDontSee('id="unitBadge-labanalysis"' . "\n" . 'COMPLETED', false);

        $this->assertSame(
            1,
            substr_count($reviewResp->getContent(), '/Lab_Analysis/expelling-report/' . urlencode($caseNumber) . '/pdf'),
            'Suspect Expelling Report must never appear more than once for a suspect in Attached Report Files'
        );

        $noExpelResp = $this->actingAs($head)->postJson('/cases', [
            'title' => 'Regular Lab Case',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Yaw Boateng',
            'raid_location' => 'Tema',
            'arrest_date' => '2026-11-27',
            'holding_facility' => 'NACOC Holding Cell',
        ]);
        $noExpelResp->assertStatus(200)
            ->assertJsonPath('expelling_report', null);

        $noExpelCaseNo = SingleSuspectCase::where('suspect_name', 'Yaw Boateng')->value('case_number');
        $this->assertNotEmpty($noExpelCaseNo);
        $noExpelReview = $this->actingAs($head)->get('/cases/' . urlencode($noExpelCaseNo) . '/review?from=Lab_Analysis');
        $noExpelReview->assertStatus(200)
            ->assertDontSee('Suspect Expelling Report (Yaw Boateng).pdf');
    }

    #[Test]
    public function expelling_report_table_supports_pagination_and_query_string(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $case = SingleSuspectCase::create([
                'case_number' => "NCC-2026-EXP-{$i}",
                'title' => "Expel Case {$i}",
                'unit_name' => 'Lab Analysis',
                'suspect_name' => "Expel Suspect {$i}",
                'passport_number' => "G1000{$i}",
                'flight_number' => "BA 0{$i}",
                'destination' => 'London Heathrow',
                'substance_expelled' => 'Cocaine Pellets',
                'status' => 'Approved',
                'user_id' => $head->id,
            ]);
            \App\Models\SuspectExpellingReport::create([
                'case_number' => $case->case_number,
                'single_suspect_case_id' => $case->id,
                'suspect_name' => $case->suspect_name,
                'passport_number' => $case->passport_number,
                'flight_number' => $case->flight_number,
                'destination' => $case->destination,
                'substance_expelled' => $case->substance_expelled,
                'status' => 'Generated',
                'generated_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $page1 = $this->actingAs($head)->get('/Lab_Analysis/expelling-report?page=1&per_page=2&search=Cocaine');
        $page1->assertStatus(200)
            ->assertSee('Showing')
            ->assertSee('results')
            ->assertSee('per_page=2', false)
            ->assertSee('search=Cocaine', false)
            ->assertSee('View Case')
            ->assertDontSee('View Docket');
    }

    #[Test]
    public function expelling_report_search_filters_by_suspect_passport_flight_airline_destination_and_substance_via_get_and_ajax(): void
    {
        $head = User::factory()->create([
            'unit' => 'Forensic Laboratory',
            'is_head' => true,
            'is_approved' => true,
        ]);

        $c1 = SingleSuspectCase::create([
            'case_number' => 'NCC-2026-S1',
            'title' => 'Search Case 1',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Mark Mensah',
            'passport_number' => 'G634636',
            'flight_number' => 'GA 345',
            'airline' => 'Qatar Airways',
            'destination' => 'Brazil',
            'substance_expelled' => 'Cocaine',
            'arrest_date' => '2026-11-29',
            'status' => 'Approved',
            'user_id' => $head->id,
        ]);

        $c2 = SingleSuspectCase::create([
            'case_number' => 'NCC-2026-S2',
            'title' => 'Search Case 2',
            'unit_name' => 'Lab Analysis',
            'suspect_name' => 'Joe Hanson',
            'passport_number' => 'G534563',
            'flight_number' => 'BA 074',
            'airline' => 'British Airways',
            'destination' => 'Berlin',
            'substance_expelled' => '45 Pellets Heroin',
            'arrest_date' => '2026-10-15',
            'status' => 'Approved',
            'user_id' => $head->id,
        ]);

        \App\Models\SuspectExpellingReport::create([
            'case_number' => $c1->case_number,
            'single_suspect_case_id' => $c1->id,
            'suspect_name' => 'Mark Mensah',
            'passport_number' => 'G634636',
            'flight_number' => 'GA 345',
            'airline' => 'Qatar Airways',
            'destination' => 'Brazil',
            'substance_expelled' => 'Cocaine',
            'date_of_arrest' => '2026-11-29',
            'status' => 'Generated',
            'generated_at' => now(),
        ]);

        \App\Models\SuspectExpellingReport::create([
            'case_number' => $c2->case_number,
            'single_suspect_case_id' => $c2->id,
            'suspect_name' => 'Joe Hanson',
            'passport_number' => 'G534563',
            'flight_number' => 'BA 074',
            'airline' => 'British Airways',
            'destination' => 'Berlin',
            'substance_expelled' => '45 Pellets Heroin',
            'date_of_arrest' => '2026-10-15',
            'status' => 'Generated',
            'generated_at' => now()->subMinute(),
        ]);

        // Full page loads ajax-table engine & live search bindings and formats dates as dd-mm-yyyy
        $fullPage = $this->actingAs($head)->get('/Lab_Analysis/expelling-report');
        $fullPage->assertOk()
            ->assertSee('js/ajax-table.js', false)
            ->assertSee('id="expellingFilterForm"', false)
            ->assertSee('id="expellingTableContainer"', false)
            ->assertSee('29-11-2026')
            ->assertDontSee('2026-11-29');

        foreach (['Mark Mensah', 'G634636', 'GA345', 'Qatar', 'Brazil', 'Cocaine', '29-11-2026'] as $query) {
            $res = $this->actingAs($head)->get('/Lab_Analysis/expelling-report?search=' . urlencode($query));
            $res->assertOk()
                ->assertSee('Mark Mensah')
                ->assertSee('29-11-2026')
                ->assertDontSee('Joe Hanson');

            $ajaxRes = $this->actingAs($head)->get('/Lab_Analysis/expelling-report?search=' . urlencode($query), [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);
            $ajaxRes->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('stats.total', 1);
            $this->assertStringContainsString('Mark Mensah', $ajaxRes->json('html'));
            $this->assertStringContainsString('29-11-2026', $ajaxRes->json('html'));
            $this->assertStringNotContainsString('Joe Hanson', $ajaxRes->json('html'));
        }

        // Date range filter (YYYY-MM-DD from <input type="date">) continues to filter accurately
        $rangeRes = $this->actingAs($head)->get('/Lab_Analysis/expelling-report?from=2026-11-29&to=2026-11-29');
        $rangeRes->assertOk()
            ->assertSee('Mark Mensah')
            ->assertSee('29-11-2026')
            ->assertDontSee('Joe Hanson');
    }
}


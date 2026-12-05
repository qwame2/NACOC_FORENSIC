<?php

namespace Tests\Feature;

use App\Models\DpfReport;
use App\Models\Exhibit;
use App\Models\LaboratoryExaminationResult;
use App\Models\SingleSuspectCase;
use App\Models\StaffAccount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GlobalDateFormatDmyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function date_format_helpers_normalize_and_format_consistently(): void
    {
        $this->assertSame('29-11-2026', format_date_dmy('2026-11-29'));
        $this->assertSame('29-11-2026', format_date_dmy('2026-11-29 14:35:00'));
        $this->assertSame('05-11-2026', format_date_dmy('05-11-2026'));
        $this->assertSame('02-12-2026', format_date_dmy(Carbon::parse('2026-12-02 09:15:00')));
        $this->assertSame('N/A', format_date_dmy(null));
        $this->assertSame('—', format_date_dmy('', '—'));
        $this->assertSame('N/A', format_date_dmy('N/A'));

        $this->assertSame('29-11-2026 2:35 PM', format_datetime_dmy('2026-11-29 14:35:00'));
        $this->assertSame('2026-11-29', normalize_date_ymd('29-11-2026'));
        $this->assertSame('2026-11-05', normalize_date_ymd('05-11-2026'));
        $this->assertSame('2026-11-29', normalize_date_ymd('2026-11-29'));
        $this->assertNull(normalize_date_ymd(''));
    }

    #[Test]
    public function global_views_reports_tables_and_clocks_display_dd_mm_yyyy_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:15:30', 'UTC'));

        $head = User::factory()->create([
            'unit'        => 'Forensic Directorate',
            'is_staff'    => false,
            'is_head'     => true,
            'is_approved' => true,
        ]);

        $officer = User::factory()->create([
            'unit'        => 'Crime Scene Support',
            'is_staff'    => true,
            'is_head'     => false,
            'is_approved' => true,
        ]);
        $officer->forceFill(['created_at' => Carbon::parse('2026-04-09 08:00:00')])->saveQuietly();

        $staffOfficer = StaffAccount::create([
            'fullname'     => 'Kofi Staff Officer',
            'username'     => 'kofi.staff',
            'service_id'   => 'SD-9910',
            'phone_number' => '0240009910',
            'email'        => 'kofi.staff@example.com',
            'unit'         => 'Crime Scene Support',
            'is_approved'  => true,
            'password'     => 'StrongPass!123',
        ]);
        $staffOfficer->forceFill(['created_at' => Carbon::parse('2026-04-09 08:00:00')])->saveQuietly();

        $case = SingleSuspectCase::create([
            'case_number'       => 'NCC-2026-9901',
            'laboratory_number' => 'Lab No. 9901/FS12/2026',
            'title'             => 'Global Date Display Verification Case',
            'unit_name'         => 'Lab Analysis',
            'suspect_name'      => 'Kwesi Boateng',
            'dob'               => '1991-03-21',
            'arrest_date'       => '2026-11-29',
            'incident_date'     => '2026-11-29 09:00:00',
            'seizure_date'      => '2026-11-29',
            'status'            => 'Approved',
            'exhibit_category'  => 'Drugs',
            'user_id'           => $head->id,
        ]);
        $case->forceFill(['created_at' => Carbon::parse('2026-11-29 09:00:00')])->saveQuietly();

        LaboratoryExaminationResult::create([
            'single_suspect_case_id'   => $case->id,
            'case_number'              => $case->case_number,
            'suspect_name'             => 'Kwesi Boateng',
            'laboratory_number'        => 'Lab No. 9901/FS12/2026',
            'analyst'                  => 'Forensic Chemist',
            'date_received'            => '2026-11-29',
            'date_started'             => '2026-11-30',
            'date_completed'           => '2026-12-01',
            'presumptive_result'       => 'YES',
            'confirmatory_result'      => 'YES',
            'substance_identification' => 'Cocaine',
            'has_saved'                => true,
        ]);

        DpfReport::create([
            'dpf_code'               => 'DPF-9901',
            'case_number'            => $case->case_number,
            'single_suspect_case_id' => $case->id,
            'investigation_date'     => '2026-11-29',
            'location_post'          => 'Kotoka Cargo Bay',
            'devices_retrieved'      => '1 iPhone 15',
            'quantity'               => '1',
            'user_id'                => $head->id,
            'status'                 => 'active',
        ]);

        Exhibit::create([
            'single_suspect_case_id' => $case->id,
            'exhibit_number'         => 'EXH-9901',
            'commodity_name'         => 'Cocaine Exhibit',
            'exhibit_category'       => 'Drugs',
            'date_seized'            => '2026-11-29',
            'seizure_location'       => 'Airport Cargo',
            'status'                 => 'In Vault',
        ]);

        // 1. Login page & masthead UTC clocks
        $this->get('/login')->assertOk()->assertSee('${day}-${month}-${year}', false);
        $casesHtml = $this->actingAs($head)->get('/cases')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/\b' . preg_quote(gmdate('d-m-Y'), '/') . '\s+\d{1,2}:\d{2}:\d{2}\s+(AM|PM)\s+UTC\b/', $casesHtml);

        // 2. Forensic Head Cases Register & History & Personnel Roster
        $headCases = $this->actingAs($head)->get('/Forensic_Head/cases')->assertOk();
        $headCases->assertSee('29-11-2026');

        $historyResp = $this->actingAs($head)->get('/history?unit=All+Units')->assertOk();
        $historyResp->assertSee('29-11-2026');

        $rosterResp = $this->actingAs($head)->get('/Forensic_Head/personnel-roster')->assertOk();
        $rosterResp->assertSee('Joined 09-04-2026');

        // 3. Field Officers page header clock & enrollment
        $foResp = $this->actingAs($head)->get('/field-officers')->assertOk();
        $foResp->assertSee('Enrolled 09-04-2026');
        $this->assertMatchesRegularExpression('/\b' . preg_quote(gmdate('d-m-Y'), '/') . '\s+\d{1,2}:\d{2}:\d{2}\s+(AM|PM)\s+UTC\b/', $foResp->getContent());

        // 4. DG / HOF Suspect Report Preview
        $previewResp = $this->actingAs($head)->get('/Forensic_Head/cases/suspect-report-preview')->assertOk();
        $previewResp->assertSee('29-11-2026');

        // 5. Case PDF renders d-m-Y UTC date and d-m-Y lab timeline dates
        $casePdf = $this->actingAs($head)->get("/cases/{$case->case_number}/pdf")->assertOk();
        $casePdf->assertSee('DATE: ' . date('d-m-Y g:i A') . ' UTC')
            ->assertSee('29-11-2026')
            ->assertSee('30-11-2026')
            ->assertSee('01-12-2026');

        // 6. DPF PDF & Multi-DPF PDF render dd-mm-yyyy dates
        $dpfPdf = $this->actingAs($head)->get("/Digital_Forensics/dpf-report-pdf/{$case->case_number}")->assertOk();
        $dpfPdf->assertSee('29-11-2026')
            ->assertSee('02-12-2026');

        $multiDpf = $this->actingAs($head)->get('/Digital_Forensics/multi_dpf_pdf?cases=' . urlencode($case->case_number) . '&period=date_range&from=2026-11-15&to=2026-11-30')->assertOk();
        $multiDpf->assertViewHas('suspectReports', function ($reports) {
            return !empty($reports[0]['investigation_date']) && $reports[0]['investigation_date'] === '29-11-2026';
        });
        $multiDpf->assertDontSee('2026-11-29');

        // 7. Lab review page timeline renders dd-mm-yyyy while edit form <input type="date"> keeps YYYY-MM-DD
        $labReview = $this->actingAs($head)->get("/Lab_Analysis/cases/{$case->case_number}/review")->assertOk();
        $labReview->assertSee('Received: <strong class="text-blue-900">29-11-2026</strong>', false)
            ->assertSee('Started: <strong class="text-amber-900">30-11-2026</strong>', false)
            ->assertSee('Completed: <strong class="text-emerald-900">01-12-2026</strong>', false);

        $screeningCreate = $this->actingAs($head)->get('/Lab_Analysis/drug-screening/create')->assertOk();
        $screeningCreate->assertSee('type="date"', false)
            ->assertSee('value="' . date('Y-m-d') . '"', false);

        // 7. Evidence Management Chain of Custody modal payload carries d-m-Y H:i:s
        $cocResp = $this->actingAs($head)->get('/Evidence_Management/chain-of-custody')->assertOk();
        $cocResp->assertSee(now()->format('d-m-Y') . ' ', false);

        Carbon::setTestNow();
    }
}

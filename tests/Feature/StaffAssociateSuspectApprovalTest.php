<?php

namespace Tests\Feature;

use App\Models\MultipleSuspectCase;
use App\Models\SingleSuspectCase;
use App\Models\StaffCaseSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StaffAssociateSuspectApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function createPrimaryCase(): SingleSuspectCase
    {
        return SingleSuspectCase::create([
            'case_number'        => 'NCC-ASSOC-TEST-001',
            'title'              => 'Republic v Kofi Boateng',
            'suspect_name'       => 'Kofi Boateng',
            'status'             => 'Approved',
            'case_status'        => 'Under Investigation',
            'priority'           => 'HIGH',
            'unit_name'          => 'Crime Scene Support',
            'submitting_officer' => 'Insp. Darko',
            'docket_data'        => [
                'suspects' => [
                    [
                        'suspect_name' => 'Kofi Boateng',
                        'role'         => 'Primary Suspect',
                    ],
                ],
            ],
        ]);
    }

    #[Test]
    public function staff_adding_associate_suspect_creates_pending_approval_in_unit_head_reviews_and_approvals_and_persists_on_approve(): void
    {
        $case = $this->createPrimaryCase();

        $staff = User::factory()->create([
            'fullname'    => 'Ama Staff Officer',
            'unit'        => 'Crime Scene Support',
            'is_head'     => false,
            'is_approved' => true,
            'permissions' => ['edit_cases' => true, 'add_associate' => true],
        ]);

        $head = User::factory()->create([
            'fullname'    => 'Chief CSS Head',
            'unit'        => 'Crime Scene Support',
            'is_head'     => true,
            'is_approved' => true,
        ]);

        $res = $this->actingAs($staff)->post('/cases/' . $case->case_number . '/associate', [
            'associated_persons' => [
                [
                    'suspect_name' => 'Yaw Mensah',
                    'role'         => 'Co-Suspect / Accomplice',
                    'nationality'  => 'Ghanaian',
                    'gender'       => 'Male',
                ],
            ],
        ]);

        $submission = StaffCaseSubmission::where('case_number_preview', $case->case_number)->firstOrFail();

        $res->assertRedirect();
        $res->assertSessionHas('status', "Your associate suspect request has been sent to your Head of Unit for review and approval (Submission #{$submission->id}).");

        // Follow redirect to verify the flash message actually renders on the staff review page
        $followRes = $this->actingAs($staff)->get($res->headers->get('Location'));
        $followRes->assertStatus(200)
            ->assertSee('Your associate suspect request has been sent to your Head of Unit for review and approval');

        $this->assertDatabaseHas('staff_case_submissions', [
            'case_number_preview' => $case->case_number,
            'submitted_by'        => $staff->id,
            'suspect_name'        => 'Yaw Mensah',
            'status'              => 'Pending Approval',
        ]);

        $this->assertTrue((bool) ($submission->payload['is_associate_submission'] ?? false));
        $this->assertSame('associate_suspect', $submission->payload['submission_type'] ?? null);

        // Should NOT be promoted to MultipleSuspectCase before Head approval
        $this->assertDatabaseMissing('multiple_suspect_cases', [
            'case_number' => $case->case_number,
        ]);

        // Unit Head sees the request on Reviews & Approvals index and detail page
        $queueRes = $this->actingAs($head)->get('/Crime_Scene_Support/reviews-approvals');
        $queueRes->assertStatus(200)
            ->assertSee('Yaw Mensah')
            ->assertSee('Associate Suspect');

        $showRes = $this->actingAs($head)->get('/reviews-approvals/' . $submission->id);
        $showRes->assertStatus(200)
            ->assertSee('Associate Suspect Addition')
            ->assertSee('Yaw Mensah')
            ->assertSee('Yaw Mensah — Personal Booking Details');

        // Unit Head approves the request
        $approveRes = $this->actingAs($head)->post('/reviews-approvals/' . $submission->id . '/approve');
        $approveRes->assertRedirect(url('/Crime_Scene_Support/reviews-approvals'));

        $this->assertDatabaseHas('staff_case_submissions', [
            'id'                   => $submission->id,
            'status'               => 'Approved',
            'reviewed_by'          => $head->id,
            'approved_case_number' => $case->case_number,
        ]);

        $multi = MultipleSuspectCase::where('case_number', $case->case_number)->first();
        $this->assertNotNull($multi);
        $this->assertDatabaseHas('case_suspects', [
            'multiple_suspect_case_id' => $multi->id,
            'suspect_name'             => 'Yaw Mensah',
        ]);
    }
}

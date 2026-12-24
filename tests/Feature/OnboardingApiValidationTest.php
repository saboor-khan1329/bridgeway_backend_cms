<?php

namespace Tests\Feature;

use App\Jobs\SendOnboardingEmails;
use App\Models\OnboardingFormConfig;
use App\Models\OnboardingSubmission;
use App\Models\OnboardingSubmissionFile;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class OnboardingApiValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        SiteSetting::put('onboarding_enabled', '1');
        OnboardingFormConfig::create([
            'name' => 'Application',
            'is_active' => true,
            'form_config' => [
                'title' => 'Application',
                'steps' => [[
                    'id' => 'personal',
                    'title' => 'Personal',
                    'order' => 1,
                    'fields' => [
                        ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                        ['key' => 'country', 'label' => 'Country', 'type' => 'select',
                            'options' => ['uk' => 'United Kingdom', 'us' => 'United States']],
                        ['key' => 'history', 'label' => 'History', 'type' => 'repeatable',
                            'max_items' => 2, 'fields' => [
                                ['key' => 'company', 'label' => 'Company', 'type' => 'text', 'required' => true],
                            ]],
                    ],
                ]],
            ],
        ]);
    }

    public function test_valid_submission_is_stored_and_queued(): void
    {
        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => [
                'name' => 'Jane Client',
                'country' => 'uk',
                'history' => [['company' => 'Acme']],
            ]],
        ])->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseCount('onboarding_submissions', 1);
        $this->assertSame('uk', OnboardingSubmission::query()->firstOrFail()->submission_data['personal']['country']);
        Queue::assertPushed(SendOnboardingEmails::class, 1);
    }

    public function test_scalar_fields_reject_arrays_without_creating_a_submission(): void
    {
        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => ['injected' => 'value']]],
        ])->assertStatus(422)->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['personal.name']]);

        $this->assertDatabaseCount('onboarding_submissions', 0);
    }

    public function test_select_field_rejects_values_outside_its_configured_options(): void
    {
        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client', 'country' => 'not-an-option']],
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['personal.country']]);

        $this->assertDatabaseCount('onboarding_submissions', 0);
    }

    public function test_repeatable_field_rejects_non_array_rows(): void
    {
        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client', 'history' => ['bad-row']]],
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['history.0']]);

        $this->assertDatabaseCount('onboarding_submissions', 0);
    }

    public function test_disabled_fields_are_not_accepted_into_saved_submission_data(): void
    {
        $form = OnboardingFormConfig::active();
        $document = $form->form_config;
        $document['steps'][0]['fields'][] = [
            'key' => 'internal_note', 'label' => 'Internal note', 'type' => 'text', 'is_enabled' => false,
        ];
        $document['steps'][0]['fields'][2]['fields'][] = [
            'key' => 'secret', 'label' => 'Secret', 'type' => 'text', 'is_enabled' => false,
        ];
        $form->update(['form_config' => $document]);

        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => [
                'name' => 'Jane Client',
                'internal_note' => 'Injected',
                'history' => [['company' => 'Acme', 'secret' => 'Injected']],
            ]],
        ])->assertCreated();

        $saved = OnboardingSubmission::query()->firstOrFail()->submission_data['personal'];
        $this->assertArrayNotHasKey('internal_note', $saved);
        $this->assertArrayNotHasKey('secret', $saved['history'][0]);
    }

    public function test_required_file_inside_repeatable_row_is_validated(): void
    {
        $form = OnboardingFormConfig::active();
        $document = $form->form_config;
        $document['steps'][0]['fields'][2]['fields'][] = [
            'key' => 'proof', 'label' => 'Proof', 'type' => 'file', 'required' => true,
        ];
        $form->update(['form_config' => $document]);

        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => [
                'name' => 'Jane Client',
                'history' => [['company' => 'Acme']],
            ]],
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['history.0.proof']]);
        $this->assertDatabaseCount('onboarding_submissions', 0);
    }

    public function test_committed_submission_still_returns_success_if_notification_dispatch_fails(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('Queue is unavailable'));

        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client']],
        ])->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseCount('onboarding_submissions', 1);
    }

    public function test_failed_database_write_removes_files_written_before_rollback(): void
    {
        Storage::fake('local');
        $form = OnboardingFormConfig::active();
        $document = $form->form_config;
        $document['steps'][0]['fields'][] = [
            'key' => 'resume', 'label' => 'Resume', 'type' => 'file',
        ];
        $document['steps'][0]['fields'][] = [
            'key' => 'proof', 'label' => 'Proof', 'type' => 'file',
        ];
        $form->update(['form_config' => $document]);
        OnboardingSubmissionFile::creating(static function (OnboardingSubmissionFile $file): void {
            if ($file->field_key === 'proof') {
                throw new \RuntimeException('Simulated second file record failure');
            }
        });

        $this->post('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client']],
            'files' => ['personal' => [
                'resume' => UploadedFile::fake()->create('resume.pdf', 1, 'application/pdf'),
                'proof' => UploadedFile::fake()->create('proof.pdf', 1, 'application/pdf'),
            ]],
        ], ['Accept' => 'application/json'])->assertStatus(500);

        $this->assertDatabaseCount('onboarding_submissions', 0);
        $this->assertDatabaseCount('onboarding_submission_files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('onboarding'));
    }

    public function test_admin_rejects_invalid_nested_field_and_regex_configuration(): void
    {
        $this->actingAsAdmin();
        $document = OnboardingFormConfig::active()->form_config;
        $document['steps'][0]['fields'][2]['fields'][] = [
            'key' => 'bad.key', 'label' => 'Bad child', 'type' => 'text',
        ];
        $document['steps'][0]['fields'][0]['validation'] = ['pattern' => '['];

        $this->post('/admin/onboarding/forms', [
            'name' => 'Invalid configuration',
            'form_config' => json_encode($document),
            'settings' => '{}',
        ])->assertRedirect()->assertSessionHasErrors('form_config');

        $this->assertDatabaseCount('onboarding_form_configs', 1);
    }

    public function test_admin_rejects_non_scalar_config_title_without_server_error(): void
    {
        $this->actingAsAdmin();
        $document = OnboardingFormConfig::active()->form_config;
        $document['title'] = ['unexpected'];

        $this->post('/admin/onboarding/forms', [
            'name' => 'Invalid title',
            'form_config' => json_encode($document),
        ])->assertRedirect()->assertSessionHasErrors('form_config');

        $this->assertDatabaseCount('onboarding_form_configs', 1);
    }

    public function test_legacy_invalid_regex_config_returns_validation_error_instead_of_500(): void
    {
        $form = OnboardingFormConfig::active();
        $document = $form->form_config;
        $document['steps'][0]['fields'][0]['validation'] = ['pattern' => '['];
        $form->update(['form_config' => $document]);

        $this->postJson('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client']],
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['personal.name']]);
        $this->assertDatabaseCount('onboarding_submissions', 0);
    }

    public function test_legacy_malformed_file_rules_and_group_keys_do_not_crash_public_submission(): void
    {
        Storage::fake('local');
        $form = OnboardingFormConfig::active();
        $document = $form->form_config;
        $document['steps'][0]['fields'][] = [
            'key' => 'proof', 'label' => 'Proof', 'type' => 'file', 'validation' => 'invalid',
        ];
        $document['steps'][0]['fields'][] = [
            'key' => 'contact_group', 'type' => 'group_validation',
            'keys' => [['unexpected'], 'name'], 'min_filled' => 1,
        ];
        $form->update(['form_config' => $document]);

        $this->post('/api/onboarding/submit', [
            'submission_data' => ['personal' => ['name' => 'Jane Client']],
            'files' => ['personal' => ['proof' => UploadedFile::fake()->create('proof.pdf', 1, 'application/pdf')]],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertDatabaseCount('onboarding_submission_files', 1);
    }

    public function test_admin_rejects_malformed_group_keys_and_file_rule_types(): void
    {
        $this->actingAsAdmin();
        $document = OnboardingFormConfig::active()->form_config;
        $document['steps'][0]['fields'][] = [
            'key' => 'contact_group', 'type' => 'group_validation', 'keys' => [['unexpected']],
        ];
        $document['steps'][0]['fields'][] = [
            'key' => 'proof', 'type' => 'file', 'validation' => ['max_size_mb' => ['invalid']],
        ];

        $this->post('/admin/onboarding/forms', [
            'name' => 'Invalid rules',
            'form_config' => json_encode($document),
        ])->assertRedirect()->assertSessionHasErrors('form_config');

        $this->assertDatabaseCount('onboarding_form_configs', 1);
    }
}

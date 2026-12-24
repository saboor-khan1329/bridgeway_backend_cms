<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnboardingFormConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OnboardingFormController extends Controller
{
    public function index()
    {
        $configs = OnboardingFormConfig::query()
            ->withCount('submissions')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate(25);

        return view('admin.onboarding.form.index', [
            'title'   => 'Onboarding Form Configurator',
            'configs' => $configs,
        ]);
    }

    public function create()
    {
        return view('admin.onboarding.form.edit', [
            'title'  => 'Create Form Configuration',
            'config' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateFormRequest($request);

        $formConfig = $this->parseAndValidateJson($request, 'form_config');
        $settings   = $this->parseAndValidateJson($request, 'settings', true);

        $record = OnboardingFormConfig::create([
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'form_config' => $formConfig,
            'settings'    => $settings,
            'is_active'   => false,
        ]);

        return redirect()
            ->route('admin.onboarding.forms.edit', $record->id)
            ->with('success', 'Form configuration created. Activate it when ready.');
    }

    public function edit(OnboardingFormConfig $form)
    {
        return view('admin.onboarding.form.edit', [
            'title'  => 'Edit Form Configuration: ' . $form->name,
            'config' => $form,
        ]);
    }

    public function update(Request $request, OnboardingFormConfig $form)
    {
        $validated = $this->validateFormRequest($request);

        $formConfig = $this->parseAndValidateJson($request, 'form_config');
        $settings   = $this->parseAndValidateJson($request, 'settings', true);

        $form->update([
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'form_config' => $formConfig,
            'settings'    => $settings,
        ]);

        return redirect()
            ->route('admin.onboarding.forms.edit', $form->id)
            ->with('success', 'Form configuration saved.');
    }

    public function activate(OnboardingFormConfig $form)
    {
        DB::transaction(function () use ($form) {
            $form->activate();
        });

        return redirect()
            ->route('admin.onboarding.forms.index')
            ->with('success', "\"{$form->name}\" is now the active onboarding form.");
    }

    public function destroy(OnboardingFormConfig $form)
    {
        if ($form->is_active) {
            return back()->withErrors(['error' => 'Cannot delete the active form configuration. Activate another first.']);
        }

        if ($form->submissions()->exists()) {
            return back()->withErrors(['error' => 'Cannot delete a form that has submissions. Deactivate and archive instead.']);
        }

        $form->delete();

        return redirect()
            ->route('admin.onboarding.forms.index')
            ->with('success', 'Form configuration deleted.');
    }

    private function validateFormRequest(Request $request): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'form_config' => ['required', 'string'],
            'settings'    => ['nullable', 'string'],
        ]);
    }

    private function parseAndValidateJson(Request $request, string $key, bool $nullable = false): mixed
    {
        $raw = trim((string) $request->input($key, ''));

        if ($raw === '') {
            if ($nullable) {
                return null;
            }
            throw ValidationException::withMessages([$key => "The {$key} field is required."]);
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages([
                $key => 'Invalid JSON: ' . json_last_error_msg(),
            ]);
        }

        $key === 'form_config'
            ? $this->assertFormConfigShape($decoded)
            : $this->assertSettingsShape($decoded);

        return $decoded;
    }

    private function assertSettingsShape(mixed $settings): void
    {
        if ($settings === null) {
            return;
        }

        if (is_array($settings) && ($settings === [] || ! array_is_list($settings))) {
            foreach (['admin_email', 'draft_save_key', 'applicant_confirmation_subject', 'applicant_confirmation_message'] as $key) {
                if (isset($settings[$key]) && ! is_string($settings[$key])) {
                    throw ValidationException::withMessages(['settings' => "Setting {$key} must be text."]);
                }
            }

            foreach (['send_applicant_confirmation', 'show_progress', 'show_step_list', 'draft_save_enabled'] as $key) {
                if (isset($settings[$key]) && ! is_bool($settings[$key])) {
                    throw ValidationException::withMessages(['settings' => "Setting {$key} must be true or false."]);
                }
            }

            return;
        }

        throw ValidationException::withMessages([
            'settings' => 'Settings must be a JSON object.',
        ]);
    }

    private function assertFormConfigShape(mixed $config): void
    {
        $errors = [];
        $allowedTypes = [
            'text', 'email', 'tel', 'date', 'select', 'textarea', 'checkbox',
            'file', 'file_pair', 'repeatable', 'static_text', 'group_validation',
        ];

        if (! is_array($config)) {
            throw ValidationException::withMessages(['form_config' => 'Form configuration must be a JSON object.']);
        }

        if (! is_string($config['title'] ?? null) || trim($config['title']) === '') {
            $errors[] = 'Form title is required.';
        }

        $steps = $config['steps'] ?? null;
        if (! is_array($steps) || $steps === []) {
            $errors[] = 'At least one step is required.';
        }

        $seenSteps = [];
        foreach (is_array($steps) ? $steps : [] as $stepIndex => $step) {
            if (! is_array($step)) {
                $errors[] = "Step #".($stepIndex + 1).' must be an object.';
                continue;
            }

            $stepId = is_string($step['id'] ?? null) ? trim($step['id']) : '';
            if ($stepId === '' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $stepId)) {
                $errors[] = "Step #".($stepIndex + 1).' needs a stable ID using letters, numbers, dashes, or underscores.';
            } elseif (isset($seenSteps[$stepId])) {
                $errors[] = "Duplicate step ID: {$stepId}.";
            }
            $seenSteps[$stepId] = true;

            if (! is_string($step['title'] ?? null) || trim($step['title']) === '') {
                $errors[] = "Step {$stepId} needs a title.";
            }

            $fields = $step['fields'] ?? [];
            if (! is_array($fields)) {
                $errors[] = "Step {$stepId} fields must be an array.";
                continue;
            }

            $seenFields = [];
            foreach ($fields as $fieldIndex => $field) {
                if (! is_array($field)) {
                    $errors[] = "Field #".($fieldIndex + 1)." in step {$stepId} must be an object.";
                    continue;
                }

                $fieldKey = is_string($field['key'] ?? null) ? trim($field['key']) : '';
                $type = is_string($field['type'] ?? 'text') ? ($field['type'] ?? 'text') : '';

                if ($fieldKey === '' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $fieldKey)) {
                    $errors[] = "Field #".($fieldIndex + 1)." in step {$stepId} needs a stable key.";
                } elseif (isset($seenFields[$fieldKey])) {
                    $errors[] = "Duplicate field key {$fieldKey} in step {$stepId}.";
                }
                $seenFields[$fieldKey] = true;

                if (! in_array($type, $allowedTypes, true)) {
                    $errors[] = "Field {$fieldKey} has unsupported type {$type}.";
                }

                if (isset($field['label']) && ! is_string($field['label'])) {
                    $errors[] = "Field {$fieldKey} needs a text label.";
                }

                $this->assertValidationRulesShape($field, $fieldKey, $errors);

                if ($type === 'select' && ! is_array($field['options'] ?? null)) {
                    $errors[] = "Select field {$fieldKey} must have options.";
                }

                if ($type === 'repeatable' && ! is_array($field['fields'] ?? null)) {
                    $errors[] = "Repeatable field {$fieldKey} must have child fields.";
                } elseif ($type === 'repeatable') {
                    $seenChildren = [];
                    foreach ($field['fields'] as $childIndex => $child) {
                        if (! is_array($child)) {
                            $errors[] = "Child field #".($childIndex + 1)." in {$fieldKey} must be an object.";
                            continue;
                        }

                        $childKey = is_string($child['key'] ?? null) ? trim($child['key']) : '';
                        $childType = is_string($child['type'] ?? 'text') ? ($child['type'] ?? 'text') : '';
                        if ($childKey === '' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $childKey)) {
                            $errors[] = "Child field #".($childIndex + 1)." in {$fieldKey} needs a stable key.";
                        } elseif (isset($seenChildren[$childKey])) {
                            $errors[] = "Duplicate child key {$childKey} in {$fieldKey}.";
                        }
                        $seenChildren[$childKey] = true;

                        if (! in_array($childType, $allowedTypes, true) || in_array($childType, ['repeatable', 'group_validation'], true)) {
                            $errors[] = "Child field {$childKey} has unsupported type {$childType}.";
                        }
                        if ($childType === 'select' && ! is_array($child['options'] ?? null)) {
                            $errors[] = "Select child field {$childKey} must have options.";
                        }
                        if (isset($child['label']) && ! is_string($child['label'])) {
                            $errors[] = "Child field {$childKey} needs a text label.";
                        }
                        $this->assertValidationRulesShape($child, $childKey, $errors);
                    }
                }

                if ($type === 'group_validation' && (! is_array($field['keys'] ?? null)
                    || array_filter($field['keys'], static fn ($key): bool => ! is_string($key) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $key)) !== [])) {
                    $errors[] = "Group validation {$fieldKey} must list field keys.";
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['form_config' => $errors]);
        }
    }

    private function assertValidationRulesShape(array $field, string $key, array &$errors): void
    {
        if (! isset($field['validation'])) return;

        $rules = $field['validation'];
        if (! is_array($rules)) {
            $errors[] = "Validation for {$key} must be an object.";
            return;
        }

        foreach (['min', 'max', 'max_size_mb'] as $numberKey) {
            if (isset($rules[$numberKey]) && (! is_numeric($rules[$numberKey]) || (float) $rules[$numberKey] < 0)) {
                $errors[] = "Field {$key} has an invalid {$numberKey} limit.";
            }
        }

        foreach (['accept', 'pattern_message'] as $textKey) {
            if (isset($rules[$textKey]) && ! is_string($rules[$textKey])) {
                $errors[] = "Field {$key} has invalid {$textKey} text.";
            }
        }

        if (isset($rules['pattern'])) {
            $pattern = $rules['pattern'];
            if (! is_string($pattern) || strlen($pattern) > 500 ||
                @preg_match('@'.str_replace('@', '\\@', $pattern).'@', '') === false) {
                $errors[] = "Field {$key} has an invalid validation pattern.";
            }
        }
    }
}

<?php

namespace App\Services;

use App\Models\OnboardingFormConfig;
use Illuminate\Http\Request;

/**
 * Validates a submitted onboarding form against the active form configuration.
 *
 * Frontend FormData key convention:
 *   Scalars: submission_data[{stepId}][{key}]
 *   Files:   files[{stepId}][{key}]  |  files[{stepId}][{key}][front|back]
 *
 * Returns a flat { field_path => [errors] } map (empty = passed).
 */
class OnboardingValidationService
{
    public function validate(Request $request, OnboardingFormConfig $config): array
    {
        $errors = [];
        $steps  = $config->getSteps();

        foreach ($steps as $step) {
            $stepId = $step['id'];

            foreach ($step['fields'] ?? [] as $field) {
                if (! ($field['is_enabled'] ?? true)) {
                    continue;
                }

                $key  = $field['key'];
                $type = $field['type'] ?? 'text';

                if ($type === 'repeatable') {
                    $this->validateRepeatable($request, $field, $stepId, $errors);
                    continue;
                }

                if (in_array($type, ['file', 'file_pair'], true)) {
                    $this->validateFileField($request, $field, $stepId, $errors);
                    continue;
                }

                if (in_array($type, ['static_text', 'group_validation'], true)) {
                    continue;
                }

                // Error key stays as {stepId}.{key} so the frontend can map it back
                $errPath = "{$stepId}.{$key}";
                $value   = $request->input("submission_data.{$errPath}");
                $this->validateScalarField($value, $field, $errPath, $errors);
            }
        }

        $this->runGroupValidations($request, $steps, $errors);

        return $errors;
    }

    private function validateScalarField(mixed $value, array $field, string $path, array &$errors): void
    {
        $type     = $field['type'] ?? 'text';
        $required = (bool) ($field['required'] ?? false);
        $label    = is_string($field['label'] ?? null) ? $field['label'] : $path;
        $rules    = is_array($field['validation'] ?? null) ? $field['validation'] : [];

        if ($value !== null && ! is_scalar($value)) {
            $errors[$path][] = "{$label} must be a single value.";
            return;
        }

        $strValue = $value !== null ? trim((string) $value) : '';
        $isEmpty  = $strValue === '' || $value === null;

        if ($required && $isEmpty) {
            $errors[$path][] = "{$label} is required.";
            return;
        }

        if ($isEmpty) {
            return;
        }

        if ($type === 'email' && ! filter_var($strValue, FILTER_VALIDATE_EMAIL)) {
            $errors[$path][] = "{$label} must be a valid email address.";
        }

        if ($type === 'select' && ! in_array($strValue, $this->optionValues($field['options'] ?? []), true)) {
            $errors[$path][] = "{$label} must be one of the available options.";
        }

        if (isset($rules['min']) && mb_strlen($strValue) < (int) $rules['min']) {
            $errors[$path][] = "{$label} must be at least {$rules['min']} characters.";
        }

        if (isset($rules['max']) && mb_strlen($strValue) > (int) $rules['max']) {
            $errors[$path][] = "{$label} must not exceed {$rules['max']} characters.";
        }

        if (! empty($rules['pattern'])) {
            $source = $rules['pattern'];
            $matched = is_string($source) && strlen($source) <= 500
                ? @preg_match('@'.str_replace('@', '\@', $source).'@', $strValue)
                : false;
            if ($matched !== 1) {
                $errors[$path][] = is_string($rules['pattern_message'] ?? null)
                    ? $rules['pattern_message']
                    : "{$label} format is invalid.";
            }
        }

        if ($type === 'date' && $strValue !== '' && ! strtotime($strValue)) {
            $errors[$path][] = "{$label} must be a valid date.";
        }
    }

    /** Support the builder's value => label map and older list-style options. */
    private function optionValues(mixed $options): array
    {
        if (! is_array($options)) return [];

        if (! array_is_list($options)) {
            return array_map('strval', array_keys($options));
        }

        return array_values(array_filter(array_map(static function ($option): ?string {
            if (is_scalar($option)) return (string) $option;
            if (is_array($option) && is_scalar($option['value'] ?? null)) return (string) $option['value'];
            return null;
        }, $options), static fn (?string $value): bool => $value !== null));
    }

    private function validateFileField(Request $request, array $field, string $stepId, array &$errors): void
    {
        $key = $field['key'];
        $this->validateFileAtPath($request, $field, "files.{$stepId}.{$key}", "{$stepId}.{$key}", $errors);
    }

    private function validateFileAtPath(Request $request, array $field, string $filePath, string $errorPath, array &$errors): void
    {
        $key      = $field['key'];
        $required = (bool) ($field['required'] ?? false);
        $label    = is_string($field['label'] ?? null) ? $field['label'] : $key;
        $type     = $field['type'] ?? 'file';
        $rules    = is_array($field['validation'] ?? null) ? $field['validation'] : [];
        $maxMb    = is_numeric($rules['max_size_mb'] ?? null) ? (float) $rules['max_size_mb'] : 10;

        if ($type === 'file') {
            $file = $request->file($filePath);

            if ($required && ! $file) {
                $errors[$errorPath][] = "{$label} is required.";
                return;
            }

            if ($file && ! ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid())) {
                $errors[$errorPath][] = "{$label} must be a valid file.";
                return;
            }

            if ($file) {
                $this->assertAcceptedMime($file, $rules, $errorPath, $label, $errors);
                $this->assertFileSizeMb($file, $maxMb, $errorPath, $label, $errors);
            }
        }

        if ($type === 'file_pair') {
            foreach (['front', 'back'] as $side) {
                $errPath = "{$errorPath}.{$side}";
                $file    = $request->file("{$filePath}.{$side}");

                if ($required && ! $file) {
                    $errors[$errPath][] = "{$label} ({$side}) is required.";
                    continue;
                }

                if ($file && ! ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid())) {
                    $errors[$errPath][] = "{$label} ({$side}) must be a valid file.";
                    continue;
                }

                if ($file) {
                    $this->assertAcceptedMime($file, $rules, $errPath, "{$label} ({$side})", $errors);
                    $this->assertFileSizeMb($file, $maxMb, $errPath, "{$label} ({$side})", $errors);
                }
            }
        }
    }

    private function assertFileSizeMb(
        \Illuminate\Http\UploadedFile $file,
        float $maxMb,
        string $path,
        string $label,
        array &$errors,
    ): void {
        $maxBytes = (int) ($maxMb * 1_048_576);
        if ($file->getSize() > $maxBytes) {
            $errors[$path][] = "{$label} must not exceed {$maxMb} MB.";
        }
    }

    private function assertAcceptedMime(
        \Illuminate\Http\UploadedFile $file,
        array $rules,
        string $path,
        string $label,
        array &$errors,
    ): void {
        $acceptSetting = $rules['accept'] ?? 'image/jpeg,image/jpg,image/png,application/pdf';
        $accept = collect(explode(',', is_string($acceptSetting) ? $acceptSetting : 'image/jpeg,image/jpg,image/png,application/pdf'))
            ->map(fn ($mime) => trim($mime))
            ->filter()
            ->values()
            ->all();

        if ($accept !== [] && ! in_array($file->getMimeType(), $accept, true)) {
            $errors[$path][] = "{$label} must be one of: ".implode(', ', $accept).'.';
        }
    }

    private function validateRepeatable(Request $request, array $field, string $stepId, array &$errors): void
    {
        $key      = $field['key'];
        $children = $field['fields'] ?? [];
        $minItems = (int) ($field['min_items'] ?? 0);
        $maxItems = $field['max_items'] ?? null;

        $items = $request->input("submission_data.{$stepId}.{$key}", []);

        if (! is_array($items)) {
            if ($items !== null && $items !== '' && $items !== []) {
                $errors[$key][] = "{$field['label']} must be a list of records.";
            } elseif ($minItems > 0) {
                $errors[$key][] = "At least {$minItems} {$field['label']} record(s) required.";
            }
            return;
        }

        $count = count($items);

        if ($minItems > 0 && $count < $minItems) {
            $errors[$key][] = "At least {$minItems} {$field['label']} record(s) required.";
        }

        if ($maxItems !== null && $count > (int) $maxItems) {
            $errors[$key][] = "Maximum {$maxItems} {$field['label']} records allowed.";
        }

        foreach ($items as $index => $itemData) {
            if (! is_array($itemData)) {
                $errors["{$key}.{$index}"][] = "{$field['label']} record must contain fields.";
                continue;
            }
            foreach ($children as $child) {
                if (! ($child['is_enabled'] ?? true)) {
                    continue;
                }
                $childType = $child['type'] ?? 'text';
                if (in_array($childType, ['file', 'file_pair'], true)) {
                    $this->validateFileAtPath(
                        $request,
                        $child,
                        "files.{$stepId}.{$key}.{$index}.{$child['key']}",
                        "{$key}.{$index}.{$child['key']}",
                        $errors
                    );
                    continue;
                }
                $path  = "{$key}.{$index}.{$child['key']}";
                $value = $itemData[$child['key']] ?? null;
                $this->validateScalarField($value, $child, $path, $errors);
            }
        }
    }

    private function runGroupValidations(Request $request, array $steps, array &$errors): void
    {
        foreach ($steps as $step) {
            $stepId = $step['id'];

            foreach ($step['fields'] ?? [] as $field) {
                if (($field['type'] ?? '') !== 'group_validation' || ! ($field['is_enabled'] ?? true)) {
                    continue;
                }

                $keys    = array_values(array_filter(
                    is_array($field['keys'] ?? null) ? $field['keys'] : [],
                    static fn ($key): bool => is_string($key) && $key !== ''
                ));
                $minFill = (int) ($field['min_filled'] ?? 1);
                $message = is_string($field['message'] ?? null)
                    ? $field['message']
                    : 'At least one field in this group is required.';
                $path    = "{$stepId}._group." . implode('_', $keys);

                $filled = 0;
                foreach ($keys as $k) {
                    $hasFile  = $request->hasFile("files.{$stepId}.{$k}");
                    $value = $request->input("submission_data.{$stepId}.{$k}");
                    $hasValue = is_scalar($value) && trim((string) $value) !== '';
                    if ($hasFile || $hasValue) {
                        $filled++;
                    }
                }

                if ($filled < $minFill) {
                    $errors[$path][] = $message;
                }
            }
        }
    }
}

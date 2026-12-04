<?php

declare(strict_types=1);

namespace App\Http\Requests\Observatory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreObservatoryEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'integer'],
            'kind' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'involves_minor' => ['sometimes', 'boolean'],
            'minor_treatment_accepted' => ['sometimes', 'boolean'],
            'reporter_name' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->boolean('involves_minor') && ! $this->boolean('minor_treatment_accepted')) {
                $validator->errors()->add('minor_treatment_accepted', 'Marca la autorización de tratamiento para enviar un evento de un menor.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function zentraPayload(): array
    {
        $minor = $this->boolean('involves_minor');

        $payload = [
            'installation_id' => $this->integer('installation_id'),
            'kind' => (string) $this->input('kind'),
            'body' => (string) $this->input('body'),
            'reporter_role' => $minor ? 'alumno' : 'integracion',
        ];

        if ($minor) {
            $payload['is_adult'] = false;
            $payload['minor_treatment_accepted'] = true;
            $payload['is_anonymous'] = false;
        }

        $name = trim((string) $this->input('reporter_name', ''));
        if ($name !== '') {
            $payload['reporter_name'] = $name;
        }

        return $payload;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Observatory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateObservatoryEventRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(['nuevo', 'en_atencion', 'cerrado'])],
            'assigned_to_user_id' => ['nullable', 'integer'],
            'nota' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $status = $this->input('status');
            $hasAssignee = $this->filled('assigned_to_user_id');
            if (($status === null || $status === '') && ! $hasAssignee) {
                $validator->errors()->add('status', 'Indica el estado o el responsable.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function zentraPayload(): array
    {
        $payload = [
            'nota' => (string) $this->input('nota'),
        ];

        if ($this->filled('status')) {
            $payload['status'] = (string) $this->input('status');
        }

        if ($this->exists('assigned_to_user_id') && $this->input('assigned_to_user_id') !== null && $this->input('assigned_to_user_id') !== '') {
            $payload['assigned_to_user_id'] = $this->integer('assigned_to_user_id');
        }

        return $payload;
    }
}

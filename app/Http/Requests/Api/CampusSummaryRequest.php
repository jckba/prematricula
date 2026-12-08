<?php

namespace App\Http\Requests\Api;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class CampusSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->rol === UserRole::COORDINADOR;
    }

    public function rules(): array
    {
        return ['academic_period_id' => ['sometimes', 'integer', 'min:1', 'exists:academic_periods,id']];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\PlaceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-12A · sah-tidaknya transisi diperiksa PlaceAdminService. */
class ChangePlaceStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(array_column(PlaceStatus::cases(), 'value'))]];
    }
}

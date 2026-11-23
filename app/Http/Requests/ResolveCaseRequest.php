<?php

namespace App\Http\Requests;

use App\Enums\ModerationDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-7B · RESTORE (tidak terbukti, review tayang lagi) atau TAKEDOWN (terbukti, review disembunyikan). */
class ResolveCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->isAdmin() || $this->user()?->isPlaceOwner()) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(array_column(ModerationDecision::cases(), 'value'))]];
    }
}

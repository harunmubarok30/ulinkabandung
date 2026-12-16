<?php

namespace App\Http\Requests;

use App\Enums\PostReportDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolvePostReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(array_column(PostReportDecision::cases(), 'value'))]];
    }
}

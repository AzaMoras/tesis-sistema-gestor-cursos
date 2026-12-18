<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AsignarInstructorRequest extends FormRequest
{
    public function rules(): array
    {
        return ['instructor_id' => ['required', 'integer', 'min:1']];
    }

    public function attributes(): array
    {
        return ['instructor_id' => 'instructor'];
    }
}

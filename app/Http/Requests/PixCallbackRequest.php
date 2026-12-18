<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PixCallbackRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'txid' => ['required', 'string', 'regex:/^[A-Za-z0-9]{1,25}$/'],
            'amount' => ['required', 'integer:strict', 'min:1'], // centavos
            'end_to_end_id' => ['required', 'string', 'regex:/^E[A-Za-z0-9]{31}$/'],
        ];
    }
}

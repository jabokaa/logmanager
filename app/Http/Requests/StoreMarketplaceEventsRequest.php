<?php

namespace App\Http\Requests;

use App\Enums\MarketplaceEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreMarketplaceEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            '*' => ['required', 'array'],
            '*.event_id' => ['required', 'string'],
            '*.order_id' => ['required', 'string'],
            '*.type' => ['required', 'string', Rule::enum(MarketplaceEventType::class)],
            '*.occurred_at' => ['required', 'date'],
            '*.payload' => ['present', 'array'],
            '*.payload.store' => ['sometimes', 'string'],
            '*.payload.value' => ['sometimes', 'numeric'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.event_id.required' => 'O evento na posição :position precisa de um event_id.',
            '*.order_id.required' => 'O evento na posição :position precisa de um order_id.',
            '*.type.'.Enum::class => 'O tipo do evento na posição :position é inválido. Valores aceitos: '.implode(', ', MarketplaceEventType::values()).'.',
            '*.occurred_at.date' => 'O occurred_at do evento na posição :position não é uma data válida.',
            '*.payload.present' => 'O evento na posição :position precisa ter o campo payload (pode ser vazio).',
        ];
    }
}

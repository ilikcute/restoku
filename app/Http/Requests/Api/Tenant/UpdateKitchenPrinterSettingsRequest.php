<?php

namespace App\Http\Requests\Api\Tenant;

use App\Services\PrinterService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateKitchenPrinterSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kitchen_connection_type' => 'nullable|string|in:windows,network,file',
            'kitchen_address' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    $type = (string) ($this->input('kitchen_connection_type') ?: 'windows');
                    $error = PrinterService::validatePrinterAddress($type, $value);
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'kitchen_port' => 'nullable|integer|min:1|max:65535',
        ];
    }
}

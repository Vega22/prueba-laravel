<?php

namespace App\Http\Requests;

use App\DTOs\CreateTransactionDTO;
use App\Enum\PaymentGateway;
use App\Models\User;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CreatePaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $requestedUserId = $this->input('user_id');
        
        // User must be authenticated
        if (!$user) {
            return false;
        }
        
        // Users can only create payments for themselves
        // Admins or API tokens with special permissions can create for others
        if ($user->id === $requestedUserId) {
            return true;
        }
        
        // Check if user has admin role or special permission
        if ($user->hasRole('admin') ?? false) {
            return true;
        }
        
        // Check if this is a service token with payment_on_behalf permission
        $token = $user->currentAccessToken();
        if ($token && $token->can('payments:on_behalf')) {
            return true;
        }
        
        Log::warning('Unauthorized payment creation attempt', [
            'user_id' => $user->id,
            'requested_user_id' => $requestedUserId,
            'ip' => $this->ip(),
            'user_agent' => $this->userAgent(),
        ]);
        
        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                'min:1',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('status', \App\Enum\UserStatus::ACTIVE->value);
                }),
            ],
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'max:999999.99',
                function ($attribute, $value, $fail) {
                    $gateway = $this->input('gateway');
                    if ($gateway && PaymentGateway::tryFrom($gateway)?->acceptsOnlyIntegers()) {
                        // For gateways that only accept integers (like EasyMoney),
                        // ensure amount doesn't have more than 2 decimal places
                        if (round($value, 2) != $value) {
                            $fail("The {$attribute} cannot have more than 2 decimal places for the selected gateway.");
                        }
                    }
                },
            ],
            'currency' => [
                'required',
                'string',
                'size:3',
                'in:USD,EUR,GBP',
                function ($attribute, $value, $fail) {
                    $gateway = $this->input('gateway');
                    if ($gateway) {
                        try {
                            $paymentGateway = PaymentGateway::from($gateway);
                            if (!$paymentGateway->supportsCurrency($value)) {
                                $supportedCurrencies = implode(', ', $paymentGateway->supportedCurrencies());
                                $fail("The selected gateway only supports these currencies: {$supportedCurrencies}.");
                            }
                        } catch (\ValueError $e) {
                            // Gateway validation will handle invalid gateway
                        }
                    }
                },
            ],
            'gateway' => [
                'required',
                'string',
                Rule::in(PaymentGateway::values()),
            ],
            'metadata' => 'nullable|array|max:10',
            'metadata.*' => 'string|max:255',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'user_id.exists' => 'The selected user does not exist or is not active.',
            'amount.min' => 'The payment amount must be at least 0.01.',
            'amount.max' => 'The payment amount cannot exceed 999,999.99.',
            'currency.size' => 'The currency must be a 3-letter ISO code.',
            'currency.in' => 'The currency must be one of: USD, EUR, GBP.',
            'gateway.in' => 'The selected payment gateway is not supported.',
            'metadata.max' => 'Metadata cannot have more than 10 items.',
            'metadata.*.string' => 'All metadata values must be strings.',
            'metadata.*.max' => 'Metadata values cannot exceed 255 characters.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'user_id' => 'user ID',
            'metadata.*' => 'metadata value',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Normalize currency to uppercase
        if ($this->has('currency')) {
            $this->merge([
                'currency' => strtoupper($this->input('currency')),
            ]);
        }

        // Normalize gateway to lowercase
        if ($this->has('gateway')) {
            $this->merge([
                'gateway' => strtolower($this->input('gateway')),
            ]);
        }

        // Convert amount to float
        if ($this->has('amount')) {
            $this->merge([
                'amount' => (float) $this->input('amount'),
            ]);
        }
    }

    /**
     * Handle a passed validation attempt.
     */
    protected function passedValidation(): void
    {
        // Additional business logic validation
        $this->validateBusinessRules();
    }

    /**
     * Validate business rules that require multiple fields.
     */
    private function validateBusinessRules(): void
    {
        $gateway = PaymentGateway::from($this->input('gateway'));
        $amount = $this->input('amount');
        $currency = $this->input('currency');

        // Create gateway instance to check additional constraints
        try {
            $gatewayInstance = PaymentGatewayFactory::create($gateway);

            // Validate currency support (additional check)
            if (!$gatewayInstance->supportsCurrency($currency)) {
                $this->validator->errors()->add('currency', 
                    "The {$gateway->displayName()} gateway does not support {$currency}."
                );
            }

            // Check minimum amounts for specific gateways (example business rule)
            if ($gateway === PaymentGateway::SUPER_WALLETZ && $amount < 1.00) {
                $this->validator->errors()->add('amount', 
                    'SuperWalletz requires a minimum amount of 1.00.'
                );
            }

            if ($gateway === PaymentGateway::EASY_MONEY && $amount < 0.50) {
                $this->validator->errors()->add('amount', 
                    'EasyMoney requires a minimum amount of 0.50.'
                );
            }

        } catch (\Throwable $e) {
            $this->validator->errors()->add('gateway', 
                'Unable to validate gateway constraints.'
            );
        }
    }

    /**
     * Convert validated data to DTO.
     */
    public function toDTO(): CreateTransactionDTO
    {
        $validated = $this->validated();
        
        return CreateTransactionDTO::fromArray($validated);
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Check if user exists and is active
            $userId = $this->input('user_id');
            if ($userId) {
                $user = User::find($userId);
                if (!$user) {
                    $validator->errors()->add('user_id', 'The selected user does not exist.');
                } elseif ($user->status !== \App\Enum\UserStatus::ACTIVE) {
                    $validator->errors()->add('user_id', 'The selected user is not active.');
                }
            }
        });
    }
}

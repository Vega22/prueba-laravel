<?php

namespace App\Http\Requests;

use App\Enum\PaymentGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessWebhookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Webhooks don't require user authorization, but we might want to validate IP or signature
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $gateway = $this->route('gateway');
        
        $baseRules = [
            'gateway' => [
                'sometimes',
                'string',
                Rule::in(PaymentGateway::values()),
            ],
        ];

        // Gateway-specific validation rules
        return match($gateway) {
            'super_walletz', PaymentGateway::SUPER_WALLETZ->value => $this->getSuperWalletzRules(),
            default => $this->getGenericWebhookRules(),
        };
    }

    /**
     * Get validation rules for SuperWalletz webhooks.
     */
    private function getSuperWalletzRules(): array
    {
        return [
            'external_id' => 'required|string|max:255',
            'payment_id' => 'required|string|max:255',
            'status' => 'required|string|in:pending,processing,success,completed,failed,error,cancelled',
            'amount' => 'sometimes|numeric|min:0',
            'currency' => 'sometimes|string|size:3',
            'message' => 'sometimes|string|max:1000',
            'event' => 'sometimes|string|max:100',
            'webhook_id' => 'sometimes|string|max:255',
            'timestamp' => 'sometimes|integer|min:0',
        ];
    }

    /**
     * Get validation rules for generic webhooks.
     */
    private function getGenericWebhookRules(): array
    {
        return [
            'transaction_id' => 'sometimes|string|max:255',
            'external_transaction_id' => 'sometimes|string|max:255',
            'status' => 'sometimes|string|max:50',
            'event_type' => 'sometimes|string|max:100',
            'payload' => 'sometimes|array',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'external_id.required' => 'The external transaction ID is required for SuperWalletz webhooks.',
            'payment_id.required' => 'The payment ID is required for SuperWalletz webhooks.',
            'status.required' => 'The payment status is required.',
            'status.in' => 'The payment status must be one of: pending, processing, success, completed, failed, error, cancelled.',
            'currency.size' => 'The currency must be a 3-letter ISO code.',
            'timestamp.integer' => 'The timestamp must be a valid Unix timestamp.',
            'timestamp.min' => 'The timestamp cannot be negative.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Normalize status to lowercase
        if ($this->has('status')) {
            $this->merge([
                'status' => strtolower($this->input('status')),
            ]);
        }

        // Normalize currency to uppercase
        if ($this->has('currency')) {
            $this->merge([
                'currency' => strtoupper($this->input('currency')),
            ]);
        }

        // Normalize event type to lowercase
        if ($this->has('event')) {
            $this->merge([
                'event' => strtolower($this->input('event')),
            ]);
        }

        // Add gateway from route if not present in payload
        $gateway = $this->route('gateway');
        if ($gateway && !$this->has('gateway')) {
            $this->merge(['gateway' => $gateway]);
        }
    }

    /**
     * Handle a passed validation attempt.
     */
    protected function passedValidation(): void
    {
        // Additional business logic validation
        $this->validateWebhookBusinessRules();
    }

    /**
     * Validate webhook-specific business rules.
     */
    private function validateWebhookBusinessRules(): void
    {
        $gateway = $this->route('gateway') ?? $this->input('gateway');
        
        if (!$gateway) {
            return;
        }

        try {
            $paymentGateway = PaymentGateway::from($gateway);

            // Check if gateway supports webhooks
            if (!$paymentGateway->supportsWebhooks()) {
                $this->validator->errors()->add('gateway', 
                    "The {$paymentGateway->displayName()} gateway does not support webhooks."
                );
                return;
            }

            // Gateway-specific business rules
            $this->validateGatewaySpecificRules($paymentGateway);

        } catch (\ValueError $e) {
            $this->validator->errors()->add('gateway', 
                "Unsupported gateway: {$gateway}."
            );
        }
    }

    /**
     * Validate gateway-specific business rules.
     */
    private function validateGatewaySpecificRules(PaymentGateway $gateway): void
    {
        switch ($gateway) {
            case PaymentGateway::SUPER_WALLETZ:
                $this->validateSuperWalletzRules();
                break;
        }
    }

    /**
     * Validate SuperWalletz-specific business rules.
     */
    private function validateSuperWalletzRules(): void
    {
        $externalId = $this->input('external_id');
        $status = $this->input('status');

        // Validate external_id format (should be a UUID for our system)
        if ($externalId && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $externalId)) {
            $this->validator->errors()->add('external_id', 
                'The external ID must be a valid UUID.'
            );
        }

        // Validate status transitions
        if ($status) {
            $validStatuses = ['pending', 'processing', 'success', 'completed', 'failed', 'error', 'cancelled'];
            if (!in_array($status, $validStatuses)) {
                $this->validator->errors()->add('status', 
                    'Invalid status for SuperWalletz webhook.'
                );
            }
        }

        // Validate required signature header
        $signature = $this->header('X-Signature');
        if (!$signature) {
            $this->validator->errors()->add('signature', 
                'SuperWalletz webhooks must include a valid signature header.'
            );
        }
    }

    /**
     * Get the validated webhook payload.
     */
    public function getWebhookPayload(): array
    {
        $validated = $this->validated();
        
        // Remove gateway from payload if it was added from route
        unset($validated['gateway']);
        
        return $validated;
    }

    /**
     * Get the gateway from route or payload.
     */
    public function getGateway(): ?PaymentGateway
    {
        $gateway = $this->route('gateway') ?? $this->input('gateway');
        
        if (!$gateway) {
            return null;
        }

        try {
            return PaymentGateway::from($gateway);
        } catch (\ValueError $e) {
            return null;
        }
    }

    /**
     * Get webhook headers for processing.
     */
    public function getWebhookHeaders(): array
    {
        return [
            'signature' => $this->header('X-Signature'),
            'timestamp' => $this->header('X-Timestamp'),
            'event' => $this->header('X-Event'),
            'user_agent' => $this->header('User-Agent'),
            'content_type' => $this->header('Content-Type'),
        ];
    }

    /**
     * Get webhook signature.
     */
    public function getWebhookSignature(): ?string
    {
        return $this->header('X-Signature');
    }
}

<?php

namespace Database\Factories;

use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => $this->faker->unique()->randomNumber(8),
            'transaction_uuid' => Str::uuid()->toString(),
            'user_id' => User::factory(),
            'amount' => $this->faker->numberBetween(100, 100000) / 100, // $1.00 to $1,000.00
            'currency' => 'USD',
            'gateway' => $this->faker->randomElement(PaymentGateway::cases()),
            'status' => $this->faker->randomElement(PaymentStatus::cases()),
            'gateway_transaction_id' => $this->faker->optional()->uuid(),
            'failure_reason' => $this->faker->optional()->sentence(),
        ];
    }

    /**
     * Indicate that the transaction is pending.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::PENDING,
            'gateway_transaction_id' => null,
            'failure_reason' => null,
        ]);
    }

    /**
     * Indicate that the transaction is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::COMPLETED,
            'gateway_transaction_id' => $this->faker->uuid(),
            'failure_reason' => null,
        ]);
    }

    /**
     * Indicate that the transaction failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::FAILED,
            'gateway_transaction_id' => null,
            'failure_reason' => $this->faker->sentence(),
        ]);
    }

    /**
     * Indicate that the transaction is processing.
     */
    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::PROCESSING,
            'gateway_transaction_id' => $this->faker->uuid(),
            'failure_reason' => null,
        ]);
    }

    /**
     * Indicate that the transaction uses EasyMoney gateway.
     */
    public function easyMoney(): static
    {
        return $this->state(fn (array $attributes) => [
            'gateway' => PaymentGateway::EASY_MONEY,
        ]);
    }

    /**
     * Indicate that the transaction uses SuperWalletz gateway.
     */
    public function superWalletz(): static
    {
        return $this->state(fn (array $attributes) => [
            'gateway' => PaymentGateway::SUPER_WALLETZ,
        ]);
    }

    /**
     * Set a specific amount for the transaction.
     */
    public function amount(int $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'amount' => $amount,
        ]);
    }
}

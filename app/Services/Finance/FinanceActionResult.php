<?php

namespace App\Services\Finance;

use Illuminate\Database\Eloquent\Model;

/**
 * Outcome of a staff bank action, shared by the admin pages and the public API so
 * both report the same result for the same request.
 */
final readonly class FinanceActionResult
{
    public function __construct(
        public bool $successful,
        public string $code,
        public string $message,
        public ?Model $subject = null,
    ) {}

    public static function success(string $message, ?Model $subject = null, string $code = 'ok'): self
    {
        return new self(true, $code, $message, $subject);
    }

    public static function refused(string $code, string $message, ?Model $subject = null): self
    {
        return new self(false, $code, $message, $subject);
    }

    /**
     * The flash payload the admin pages show for this result.
     *
     * @return array{alert-message: string, alert-type: string}
     */
    public function toAlert(): array
    {
        return [
            'alert-message' => $this->message,
            'alert-type' => $this->successful ? 'success' : 'error',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Booking\Interval;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class StoreBookingRequest extends FormRequest
{
    /** ISO 8601 with an explicit offset: a time without one is ambiguous. */
    private const string INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'resource_id' => ['required', 'integer', 'exists:resources,id'],
            'starts_at' => ['required', 'string', 'regex:'.self::INSTANT],
            'ends_at' => ['required', 'string', 'regex:'.self::INSTANT, 'after:starts_at'],
            'idempotency_key' => ['required', 'string', 'between:1,255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'starts_at.regex' => 'Use ISO 8601 with an offset, e.g. 2027-03-01T10:00:00-03:00.',
            'ends_at.regex' => 'Use ISO 8601 with an offset, e.g. 2027-03-01T11:00:00-03:00.',
            'idempotency_key.required' => 'Send an Idempotency-Key header so the request can be retried safely.',
        ];
    }

    public function requestedInterval(): Interval
    {
        return new Interval(
            CarbonImmutable::parse($this->string('starts_at')->toString()),
            CarbonImmutable::parse($this->string('ends_at')->toString()),
        );
    }

    public function idempotencyKey(): string
    {
        return $this->string('idempotency_key')->toString();
    }

    /** Hash of what defines the booking, so a retry with the same key must ask for the same thing. */
    public function fingerprint(): string
    {
        $i = $this->requestedInterval();

        return hash('sha256', implode('|', [$this->integer('resource_id'), $i->start->toIso8601ZuluString(), $i->end->toIso8601ZuluString()]));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }
}

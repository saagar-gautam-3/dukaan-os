<?php

declare(strict_types=1);

namespace App\Http\Requests\Udhar;

use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Throwable;

final class CustomerStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $timezone = TenantContext::has()
            ? (string) (TenantContext::shop()->timezone ?: 'Asia/Kathmandu')
            : (string) config('app.timezone', 'UTC');
        $today = Carbon::now($timezone)->toDateString();

        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:'.$today,
                'after_or_equal:from',
                function (string $attribute, mixed $value, Closure $fail) use ($timezone): void {
                    $from = $this->input('from');

                    if (! is_string($from) || ! is_string($value)) {
                        return;
                    }

                    try {
                        $start = Carbon::parse($from, $timezone)->startOfDay();
                        $end = Carbon::parse($value, $timezone)->startOfDay();
                    } catch (Throwable) {
                        return; // The format rules report malformed dates.
                    }

                    if ($start->diffInDays($end) > 366) {
                        $fail(__('udhar.statement_range_too_long'));
                    }
                },
            ],
        ];
    }
}

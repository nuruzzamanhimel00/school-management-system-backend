<?php

use App\Enums\SystemRole;
use App\Services\Pdf\PdfFormat;
use App\Support\SettingsRepository;

function setting(string $group, array $values): void
{
    app(SettingsRepository::class)->setMany($group, $values);
}

it('sends the school preferences with the session and the public site', function () {
    signInAs(SystemRole::Admin);

    $defaults = ['timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'currency_symbol' => '৳', 'working_days' => [1, 2, 3, 4, 5], 'period_minutes' => 45];

    // The session also carries the logo address (null while the default logo is used).
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.school', [...$defaults, 'logo_url' => null]);
    $this->getJson('/api/v1/public/site')->assertOk()->assertJsonPath('data.school', $defaults);

    setting('general', ['currency' => 'AED', 'timezone' => 'Asia/Kolkata']);
    setting('academic', ['working_days' => 'sat,sun,mon', 'weekend_days' => 'tue', 'period_minutes' => '40']);

    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.school', [
        'timezone' => 'Asia/Kolkata', 'currency' => 'AED', 'currency_symbol' => 'AED ', 'working_days' => [0, 1, 2], 'period_minutes' => 40, 'logo_url' => null,
    ]);
});

it('treats an empty working-day list as every day that is not weekend', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/academic', ['working_days' => '', 'weekend_days' => 'fri'])
        ->assertOk()->assertJsonPath('data.working_days', '')->assertJsonPath('data.weekend_days', 'fri');
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.school.working_days', [0, 1, 2, 3, 4, 5]);

    $this->putJson('/api/v1/admin/settings/academic', ['weekend_days' => ''])->assertOk()->assertJsonPath('data.weekend_days', '');
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.school.working_days', [0, 1, 2, 3, 4, 5, 6]);
});

it('validates day lists and the currency code', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/academic', ['working_days' => 'sunday', 'weekend_days' => 'fri,xyz'])
        ->assertUnprocessable()->assertJsonValidationErrors(['working_days', 'weekend_days']);
    $this->putJson('/api/v1/admin/settings/academic', ['working_days' => 'sun,fri', 'weekend_days' => 'fri,sat'])
        ->assertUnprocessable()->assertJsonValidationErrors('weekend_days');
    // Only one list sent: it is checked against the saved (or default) other one.
    $this->putJson('/api/v1/admin/settings/academic', ['working_days' => 'sun,sat'])
        ->assertUnprocessable()->assertJsonValidationErrors('working_days');
    $this->putJson('/api/v1/admin/settings/academic', ['period_minutes' => 50])->assertOk();

    foreach (['taka', 'usd', 'US'] as $currency) {
        $this->putJson('/api/v1/admin/settings/general', ['currency' => $currency])
            ->assertUnprocessable()->assertJsonValidationErrors('currency');
    }
});

it('writes money in the chosen currency and grouping', function () {
    expect(PdfFormat::money('1234567'))->toBe('৳12,34,567.00');

    setting('general', ['currency' => 'USD']);
    expect(PdfFormat::money('1234567'))->toBe('$1,234,567.00')->and(PdfFormat::money('-950.5'))->toBe('-$950.50');

    setting('general', ['currency' => 'PKR']);
    expect(PdfFormat::money('1234567'))->toBe('PKR 12,34,567.00');
});

it('applies the saved time zone immediately and to queued jobs', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/general', ['timezone' => 'Asia/Tokyo'])->assertOk();

    expect(date_default_timezone_get())->toBe('Asia/Tokyo')
        ->and(config('app.timezone'))->toBe('Asia/Tokyo')
        ->and(now()->toIso8601String())->toEndWith('+09:00');

    // A long-running worker that started with another zone.
    date_default_timezone_set('Asia/Dhaka');
    config(['app.timezone' => 'Asia/Dhaka']);
    dispatch(function (): void {
        cache()->put('timezone_in_job', date_default_timezone_get());
    });

    expect(cache()->get('timezone_in_job'))->toBe('Asia/Tokyo');
});

it('marks attendance days outside the working week as off', function () {
    $fx = routineFixture();
    signInAs(SystemRole::SuperAdmin);
    $offDay = fn (string $date) => $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=$date")
        ->assertOk()->json('data.off_day');

    // 2030-01-05 is a Saturday, 2030-01-07 a Monday.
    expect($offDay('2030-01-05'))->toBe('weekend')->and($offDay('2030-01-07'))->toBeNull();

    setting('academic', ['working_days' => 'sat,sun', 'weekend_days' => 'fri']);

    expect($offDay('2030-01-05'))->toBeNull()->and($offDay('2030-01-07'))->toBe('weekend');
});

it('refuses a routine entry on an off day and keeps columns that already hold classes', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['day_of_week' => 0]))
        ->assertUnprocessable()->assertJsonValidationErrors('day_of_week');
    $this->postJson('/api/v1/admin/routines/check-conflicts', routinePayload($fx, ['day_of_week' => 6]))
        ->assertUnprocessable()->assertJsonValidationErrors('day_of_week');

    setting('academic', ['working_days' => 'sat,sun', 'weekend_days' => 'fri']);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['day_of_week' => 0]))->assertCreated();

    setting('academic', ['working_days' => 'sun,mon', 'weekend_days' => 'fri,sat']);

    // Saturday is off now but still holds a class, so its column stays.
    $days = $this->getJson("/api/v1/admin/routines?section_id={$fx['section']->id}")->assertOk()->json('data.days');
    expect(array_column($days, 'value'))->toBe([0, 1, 2]);

    $other = $this->getJson('/api/v1/admin/routines?teacher_id='.makeTeacher()->id)->json('data.days');
    expect(array_column($other, 'value'))->toBe([1, 2]);

    $week = $this->getJson("/api/v1/admin/teachers/{$fx['teacher']->id}/routine?date=2030-01-06")->assertOk()->json('data.days');
    expect(array_column($week, 'value'))->toBe([0, 1, 2]);
});

it('ends a period after the default length when no end time is given', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    setting('academic', ['period_minutes' => '35']);
    $payload = ['shift_id' => $fx['p1']->shift_id, 'name' => 'Late', 'start_time' => '13:00', 'sort_order' => 9];

    $this->postJson('/api/v1/admin/periods', $payload)->assertCreated()->assertJsonPath('data.end_time', '13:35');
    $this->postJson('/api/v1/admin/periods', [...$payload, 'start_time' => '13:20', 'end_time' => '', 'sort_order' => 10, 'name' => 'Overlap'])
        ->assertUnprocessable()->assertJsonValidationErrors('start_time');
    $this->postJson('/api/v1/admin/periods', [...$payload, 'start_time' => '23:50', 'sort_order' => 11, 'name' => 'Midnight'])
        ->assertUnprocessable()->assertJsonValidationErrors('end_time');
});

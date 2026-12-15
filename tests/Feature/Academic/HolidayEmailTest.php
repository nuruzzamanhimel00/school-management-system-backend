<?php

use App\Enums\SystemRole;
use App\Mail\HolidayMail;
use App\Models\EmailLog;
use App\Services\Mail\EmailService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

it('queues an e-mail to guardians when a holiday is added and when it is updated', function (): void {
    Bus::fake();
    $fx = routineFixture();
    ['user' => $guardian] = guardianWithChild($fx);
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/holidays', ['title' => 'Victory Day', 'title_bn' => 'বিজয় দিবস', 'start_date' => '2030-12-16', 'end_date' => '2030-12-17', 'type' => 'public'])
        ->assertCreated()->json('data.id');

    $created = EmailLog::query()->where('type', 'holiday')->where('recipient_email', $guardian->email)->firstOrFail();
    expect($created->payload)->toMatchArray(['holiday_id' => $id, 'action' => 'created']);

    $this->putJson("/api/v1/admin/holidays/$id", ['title' => 'Victory Day', 'start_date' => '2030-12-16', 'end_date' => '2030-12-18', 'type' => 'public'])->assertOk();

    expect(EmailLog::query()->where('type', 'holiday')->where('recipient_email', $guardian->email)->latest('id')->first()->payload['action'])->toBe('updated');
});

it('renders the holiday e-mail with dates, day count and the school logo', function (): void {
    Bus::fake();
    $fx = routineFixture();
    guardianWithChild($fx);
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/holidays', ['title' => 'Victory Day', 'title_bn' => 'বিজয় দিবস', 'start_date' => '2030-12-16', 'end_date' => '2030-12-18', 'type' => 'public'])->assertCreated();

    $log = EmailLog::query()->where('type', 'holiday')->firstOrFail();
    $log->forceFill(['locale' => 'bn'])->save();
    Mail::fake();
    app(EmailService::class)->deliver($log);

    Mail::assertSent(HolidayMail::class, function (HolidayMail $mail): bool {
        $html = $mail->render();

        return $mail->title === 'বিজয় দিবস' && $mail->days === 3
            && str_contains($html, 'সরকারি ছুটি') && str_contains($html, 'class="logo"');
    });
});

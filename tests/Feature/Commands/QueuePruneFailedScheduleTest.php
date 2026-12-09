<?php

declare(strict_types=1);

namespace Agenciafmd\Admix\Tests\Feature\Commands;

use Agenciafmd\Admix\Providers\CommandServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('schedules the failed jobs prune daily, keeping the last 30 days', function (): void {
    config()->set('filament-admix.schedule.minutes', '17');
    app()->instance(Schedule::class, new Schedule);

    new CommandServiceProvider(app())->boot();

    $events = collect(resolve(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str($event->command ?? '')->contains('queue:prune-failed'))
        ->values();

    expect($events)->toHaveCount(1)
        ->and($events->first()->command)->toContain('--hours=720')
        ->and($events->first()->expression)->toBe('17 3 * * *');
});

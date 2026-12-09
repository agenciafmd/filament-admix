<?php

declare(strict_types=1);

namespace Agenciafmd\Admix\Tests\Feature;

use Agenciafmd\Admix\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('shows the jobs monitor pages in the admix panel', function (string $route): void {
    actingAs(User::factory()->create()->fresh(), 'admix-web');

    get(route($route))->assertOk();
})->with([
    'filament.admix.resources.queue-monitors.index',
    'filament.admix.resources.queue-monitors.failures',
]);

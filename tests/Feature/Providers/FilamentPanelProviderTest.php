<?php

declare(strict_types=1);

namespace Agenciafmd\Admix\Tests\Feature\Providers;

use Agenciafmd\Admix\Providers\FilamentPanelProvider;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Foundation\PackageManifest;
use Tests\TestCase;

pest()->extend(TestCase::class);

final class DiscoveredPlugin implements Plugin
{
    public function getId(): string
    {
        return 'discovered';
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        //
    }
}

final class ConfiguredPlugin implements Plugin
{
    public function getId(): string
    {
        return 'configured';
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        //
    }
}

/**
 * Monta o painel do admix com os plugins que os pacotes instalados declaram no composer.json.
 *
 * @param  array<string, array<string, mixed>>  $packages
 */
function admixPanel(array $packages): Panel
{
    resolve(PackageManifest::class)->manifest = $packages;

    return new FilamentPanelProvider(app())->panel(Panel::make());
}

it('registers the plugins declared by the installed packages along with the configured ones', function (): void {
    config()->set('filament-admix.plugins', [ConfiguredPlugin::class]);

    $panel = admixPanel([
        'agenciafmd/filament-discovered' => ['filament-admix-plugins' => [DiscoveredPlugin::class]],
    ]);

    expect($panel->hasPlugin('discovered'))->toBeTrue()
        ->and($panel->hasPlugin('configured'))->toBeTrue();
});

it('ignores declared plugins whose class does not exist', function (): void {
    config()->set('filament-admix.plugins', []);

    $panel = admixPanel([
        'agenciafmd/filament-missing' => ['filament-admix-plugins' => ['Agenciafmd\Missing\MissingPlugin']],
    ]);

    expect(array_keys($panel->getPlugins()))->not->toContain('missing');
});

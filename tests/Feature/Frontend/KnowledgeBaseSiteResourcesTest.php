<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Models\Theme;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\Tests\Packages\PackagesTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;

uses(PackagesTestCase::class);

it('selects the requested site theme resources without a CMS page', function (): void {
    $language = Language::factory()->createOne(['code' => 'en', 'status' => true]);

    foreach (['help', 'support'] as $name) {
        $theme = Theme::factory()->createOne([
            'key' => $name,
            'meta' => ['assets' => ['build/' . $name . '.css']],
        ]);
        $site = Site::factory()->theme($theme)->language($language)
            ->withTranslations($language)->createOne(['status' => true]);
        SiteDomain::query()->create([
            'site_id' => $site->id,
            'domain' => $name . '.test',
            'scheme' => 'https',
            'language_id' => $language->id,
            'status' => true,
            'default' => true,
        ]);
    }

    foreach (['help' => 'support', 'support' => 'help'] as $name => $other) {
        $resources = BuildKnowledgeBaseFrontendResourcesAction::run(
            Request::create('https://' . $name . '.test/docs'),
        );

        expect($resources->headHtml)->toContain('/build/' . $name . '.css')
            ->not->toContain('/build/' . $other . '.css');
    }

    $standaloneResources = BuildKnowledgeBaseFrontendResourcesAction::run(
        Request::create('https://standalone.test/docs'),
    );

    expect($standaloneResources->headHtml)->not->toContain('/build/help.css')->not->toContain('/build/support.css');
});

it('renders the standalone resources, and reports it, when the host site cannot be loaded', function (): void {
    Exceptions::fake();
    $language = Language::factory()->createOne(['code' => 'en', 'status' => true]);
    $theme = Theme::factory()->createOne(['key' => 'help', 'meta' => ['assets' => ['build/help.css']]]);
    $site = Site::factory()->theme($theme)->language($language)
        ->withTranslations($language)->createOne(['status' => true]);
    SiteDomain::query()->create([
        'site_id' => $site->id,
        'domain' => 'help.test',
        'scheme' => 'https',
        'language_id' => $language->id,
        'status' => true,
        'default' => true,
    ]);
    // A site with no translation for its domain's language cannot be loaded by Core's resolver.
    $site->translations()->delete();

    $resources = BuildKnowledgeBaseFrontendResourcesAction::run(Request::create('https://help.test/docs'));

    expect($resources->headHtml)->not->toContain('/build/help.css');
    Exceptions::assertReported(fn (Exception $exception): bool => str_contains($exception->getMessage(), 'No translation found for site'));
});

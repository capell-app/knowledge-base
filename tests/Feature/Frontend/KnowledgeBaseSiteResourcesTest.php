<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Models\Theme;
use Capell\KnowledgeBase\Actions\BuildKnowledgeBaseFrontendResourcesAction;
use Capell\Tests\Packages\PackagesTestCase;
use Illuminate\Http\Request;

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

    expect($standaloneResources->headHtml)->not->toContain('/build/help.css', '/build/support.css');
});

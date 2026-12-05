<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Actions;

use Capell\Core\Data\Rendering\FrontendResourceContextData;
use Capell\Core\Data\Rendering\FrontendRuntimeManifestData;
use Capell\Core\Enums\Rendering\RenderingStrategyEnum;
use Capell\Core\Exceptions\SiteDomainNotFoundException;
use Capell\Core\Exceptions\UrlSiteDomainNotFoundException;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\Frontend\Actions\CollectFrontendResourceContributionsAction;
use Capell\Frontend\Actions\ResolveFrontendResourcePlanAction;
use Capell\Frontend\Contracts\FrontendResourcePlanRenderer;
use Capell\Frontend\Data\Assets\RenderedFrontendResourcesData;
use Capell\Frontend\Support\Loader\SiteLoader;
use Capell\Frontend\Support\Loader\SiteResolver;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

final class BuildKnowledgeBaseFrontendResourcesAction
{
    use AsFake;
    use AsObject;

    public function __construct(private readonly FrontendResourcePlanRenderer $renderer) {}

    public function handle(Request $request): RenderedFrontendResourcesData
    {
        $site = null;
        $language = null;
        $layout = null;
        $theme = null;
        $sites = SiteLoader::getSites();

        // Knowledge Base can serve standalone before a CMS site is installed.
        // When a site exists, resolve its real theme without inventing a Page.
        if ($sites->isNotEmpty()) {
            try {
                [$site, $language] = SiteResolver::resolve($request->fullUrl(), $sites);
            } catch (SiteDomainNotFoundException|UrlSiteDomainNotFoundException) {
                // Standalone routes also work on hosts without a CMS site.
                $site = null;
            } catch (Throwable $throwable) {
                // A site that cannot be loaded, such as one with no translation for the domain's
                // language, is a configuration fault to fix. The standalone page still renders
                // without a site's theme.
                report($throwable);

                $site = null;
            }
        }

        if ($site instanceof Site) {
            $site->loadMissing('theme');
            $layout = Layout::query()
                ->where('key', config('capell-frontend.default_layout', 'default'))->first();
            $theme = $site->theme ?? Theme::query()
                ->where('key', config('capell-frontend.foundation_theme', 'default'))->first();
        }

        $context = new FrontendResourceContextData(
            page: null,
            site: $site,
            language: $language,
            layout: $layout,
            theme: $theme,
            runtime: FrontendRuntimeManifestData::forRenderingStrategy(RenderingStrategyEnum::BladeOnly),
        );
        $contributions = CollectFrontendResourceContributionsAction::run($context);
        $plan = ResolveFrontendResourcePlanAction::run($contributions);

        return $this->renderer->render($plan, $context);
    }
}

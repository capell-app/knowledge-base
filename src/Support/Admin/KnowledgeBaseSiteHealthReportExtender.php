<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Support\Admin;

use Capell\Admin\Contracts\Diagnostics\SiteHealthReportExtender;
use Capell\Admin\Data\Diagnostics\DiagnosticCheckData;
use Capell\Admin\Data\Diagnostics\DiagnosticSectionData;
use Capell\KnowledgeBase\Filament\Resources\Collections\KnowledgeBaseCollectionResource;
use Capell\KnowledgeBase\Health\KnowledgeBaseHealthCheck;
use Override;

/** Names the public collections nobody has confirmed on the Site Health page, as a warning. */
final readonly class KnowledgeBaseSiteHealthReportExtender implements SiteHealthReportExtender
{
    public function __construct(private KnowledgeBaseHealthCheck $healthCheck) {}

    /** @return list<DiagnosticSectionData> */
    #[Override]
    public function sections(): array
    {
        $result = $this->healthCheck->collectionVisibilityCheck();

        return [new DiagnosticSectionData(
            label: (string) __('capell-knowledge-base::generic.admin.resources.collections'),
            checks: [new DiagnosticCheckData(
                status: $result->passed ? 'green' : 'amber',
                label: $result->label,
                detail: $result->message,
                remediation: $result->remediation,
                fixUrl: $result->passed || ! KnowledgeBaseCollectionResource::canViewAny() ? null : KnowledgeBaseCollectionResource::getUrl(),
            )],
        )];
    }
}

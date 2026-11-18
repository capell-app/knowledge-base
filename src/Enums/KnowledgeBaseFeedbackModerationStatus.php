<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Enums;

use Filament\Support\Contracts\HasLabel;
use Override;

enum KnowledgeBaseFeedbackModerationStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    #[Override]
    public function getLabel(): string
    {
        return __('capell-knowledge-base::generic.admin.feedback.status.' . $this->value);
    }
}

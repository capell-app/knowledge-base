<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Enums;

use Filament\Support\Contracts\HasLabel;

enum KnowledgeBaseCollectionVisibility: string implements HasLabel
{
    case Public = '1';
    case Private = '0';

    public function getLabel(): string
    {
        return (string) __('capell-knowledge-base::generic.admin.visibility.' . ($this === self::Public ? 'public' : 'private'));
    }
}

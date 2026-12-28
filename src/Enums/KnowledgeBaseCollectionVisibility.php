<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Enums;

use Filament\Support\Contracts\HasLabel;

enum KnowledgeBaseCollectionVisibility: string implements HasLabel
{
    case Public = '1';
    case Private = '0';

    public static function fromIsPublic(bool $isPublic): self
    {
        return $isPublic ? self::Public : self::Private;
    }

    /** Anything but a clear "public" is private, so a value nobody expected never publishes a collection. */
    public static function isPublic(mixed $visibility): bool
    {
        return ($visibility instanceof self ? $visibility : self::tryFrom(is_scalar($visibility) ? (string) $visibility : '')) === self::Public;
    }

    public function getLabel(): string
    {
        return (string) __('capell-knowledge-base::generic.admin.visibility.' . ($this === self::Public ? 'public' : 'private'));
    }
}

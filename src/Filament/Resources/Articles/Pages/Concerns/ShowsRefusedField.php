<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** A slug or version that is taken is noticed only while saving. The closed "More" opens then, as for any other mistake. */
trait ShowsRefusedField
{
    /** @param  Closure(): Model  $save */
    private function showingRefusedField(Closure $save): Model
    {
        try {
            return $save();
        } catch (ValidationException $validationException) {
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw $validationException;
        }
    }
}

<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles\Pages\Concerns;

use Capell\Admin\Filament\Components\Forms\Editor\RichEditor;
use Capell\Admin\Support\Editor\EditorImages;
use Capell\KnowledgeBase\Filament\Resources\Articles\ArticleTextEditor;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Text with formatting the editor cannot keep is shown and not typed in, until somebody edits it as HTML or gives that
 * formatting up. One corrected word would otherwise take it away for visitors.
 */
trait KeepsTextFormatting
{
    #[Locked]
    public bool $holdsText = false;

    public function writeTextAsHtml(string $html): void
    {
        $html = $this->withStoredPictures($html);
        $this->textEditor()?->state($html);
        $this->holdTextWithFormatting($html);
    }

    public function giveUpTextFormatting(): void
    {
        $this->holdsText = false;
    }

    protected function holdTextWithFormatting(string $html): void
    {
        $editor = $this->textEditor();

        $this->holdsText = $editor instanceof RichEditor && ArticleTextEditor::losesFormatting($editor, $html);
    }

    /** Held text is not looked through for new pictures when it is saved, so a picture just added is stored now. */
    private function withStoredPictures(string $html): string
    {
        $editor = $this->textEditor();

        $stored = EditorImages::replace($html, static function (string $id) use ($editor): ?array {
            $upload = $editor?->getUploadedFileAttachment($id);

            if (! $upload instanceof TemporaryUploadedFile) {
                return null;
            }

            $stored = $editor->saveUploadedFileAttachment($upload);

            return is_string($stored) ? ['id' => $stored, 'src' => $editor->getFileAttachmentUrl($stored)] : null;
        });

        return is_string($stored) ? $stored : $html;
    }

    private function textEditor(): ?RichEditor
    {
        $editor = $this->form->getFlatFields(withHidden: true)['body'] ?? null;

        return $editor instanceof RichEditor ? $editor : null;
    }
}

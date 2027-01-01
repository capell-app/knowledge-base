<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Filament\Resources\Articles;

use Capell\Admin\Filament\Components\Forms\Editor\RichEditor;
use Capell\Admin\Support\Editor\StoredHtml\StoredHtmlDocument;
use Capell\Admin\Support\Editor\StoredHtml\StoredHtmlStateCast;
use Capell\KnowledgeBase\Actions\SanitizeKnowledgeBaseArticleHtmlAction;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\CreateKnowledgeBaseArticle;
use Capell\KnowledgeBase\Filament\Resources\Articles\Pages\EditKnowledgeBaseArticle;
use DOMDocument;
use DOMElement;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;

/**
 * The text of an article, in the editor that pages and blog articles have. Text nobody changes is saved exactly as it
 * was stored. A change is written by the editor's rules, which know no jump marks or note boxes: an article that has
 * such things says so above its text, which is then changed as HTML, or here once somebody gives them up.
 */
final class ArticleTextEditor
{
    /** What visitors would miss. Everything else the editor writes in its own way looks the same to them. */
    private const array NOTICED_ATTRIBUTES = ['id', 'class', 'href', 'src', 'alt', 'colspan', 'rowspan', 'start'];

    private const array WRAPPERS = ['html', 'body', 'p', 'div', 'span', 'thead', 'tbody', 'tfoot'];

    private const array SAME_LOOK = ['b' => 'strong', 'i' => 'em', 'del' => 's', 'strike' => 's'];

    public static function make(): RichEditor
    {
        return RichEditor::make('body')
            ->label(__('capell-knowledge-base::generic.admin.fields.body'))
            ->required()
            ->extraInputAttributes(['style' => 'min-height: 20rem'])
            ->hintAction(self::htmlAction()
                ->color('gray')
                ->hidden(static fn (CreateKnowledgeBaseArticle|EditKnowledgeBaseArticle $livewire): bool => $livewire->holdsText))
            ->disabled(static fn (CreateKnowledgeBaseArticle|EditKnowledgeBaseArticle $livewire): bool => $livewire->holdsText)
            // Held text is still the text of the article, and a save needs it.
            ->dehydrated()
            ->columnSpanFull();
    }

    public static function formattingNotice(): Callout
    {
        return Callout::make(__('capell-knowledge-base::generic.admin.editor.formatting_title'))
            ->key('formattingNotice')
            ->description(__('capell-knowledge-base::generic.admin.editor.formatting_text'))
            ->warning()
            ->visible(static fn (CreateKnowledgeBaseArticle|EditKnowledgeBaseArticle $livewire): bool => $livewire->holdsText)
            ->actions([
                self::htmlAction()->button(),
                Action::make('edit_without_formatting')
                    ->label(__('capell-knowledge-base::generic.admin.editor.edit_without'))
                    ->button()
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(__('capell-knowledge-base::generic.admin.editor.edit_without_heading'))
                    ->modalDescription(__('capell-knowledge-base::generic.admin.editor.edit_without_help'))
                    ->modalSubmitActionLabel(__('capell-knowledge-base::generic.admin.editor.edit_without'))
                    ->action(static fn (CreateKnowledgeBaseArticle|EditKnowledgeBaseArticle $livewire) => $livewire->giveUpTextFormatting()),
            ])
            ->columnSpanFull();
    }

    /** Whether visitors would see less once somebody changes a word of this text in the editor. */
    public static function losesFormatting(RichEditor $editor, string $html): bool
    {
        if (trim($html) === '') {
            return false;
        }

        // Not through the editor's own way out: it remembers what it wrote last, and a save goes by that.
        $document = new StoredHtmlStateCast($editor)->read('<div>' . $html . '</div>');
        $kept = self::formatting($editor->getTipTapEditor()->setContent(StoredHtmlDocument::typed($document))->getHTML());

        return array_any(self::formatting($html), static fn (int $times, string $what): bool => $times > ($kept[$what] ?? 0));
    }

    private static function htmlAction(): Action
    {
        return Action::make('edit_html')
            ->label(__('capell-knowledge-base::generic.admin.editor.edit_html'))
            ->modalDescription(__('capell-knowledge-base::generic.admin.editor.edit_html_help'))
            ->modalSubmitActionLabel(__('capell-knowledge-base::generic.admin.editor.use_html'))
            ->modalWidth(Width::FiveExtraLarge)
            ->fillForm(static fn (Get $get): array => ['html' => $get('body')])
            ->schema([
                Textarea::make('html')
                    ->label(__('capell-knowledge-base::generic.admin.editor.html'))
                    ->required()
                    ->rows(18)
                    ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: ui-monospace, monospace']),
            ])
            // Set like stored text, so what the editor does not know is kept until somebody changes the text in it.
            ->action(static fn (array $data, CreateKnowledgeBaseArticle|EditKnowledgeBaseArticle $livewire) => $livewire->writeTextAsHtml((string) $data['html']));
    }

    /** @return array<string, int> How often each kind of formatting stands in what visitors see of this text. */
    private static function formatting(string $html): array
    {
        $public = SanitizeKnowledgeBaseArticleHtmlAction::run($html)->toHtml();

        if (trim($public) === '') {
            return [];
        }

        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $public . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);

        $found = [];

        foreach ($document->getElementsByTagName('*') as $element) {
            $tag = self::SAME_LOOK[$element->tagName] ?? $element->tagName;

            if (! in_array($tag, self::WRAPPERS, true)) {
                $found[] = $tag;
            }

            $found = [...$found, ...self::noticedAttributes($element, $tag)];
        }

        return array_count_values($found);
    }

    /** @return list<string> */
    private static function noticedAttributes(DOMElement $element, string $tag): array
    {
        $found = [];

        foreach (self::NOTICED_ATTRIBUTES as $name) {
            $value = $element->getAttribute($name);

            if ($value !== '' && (! in_array($name, ['colspan', 'rowspan', 'start'], true) || $value !== '1')) {
                $found[] = $tag . ' ' . $name . '=' . $value;
            }
        }

        return $found;
    }
}

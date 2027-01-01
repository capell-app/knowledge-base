<?php

declare(strict_types=1);

namespace Capell\KnowledgeBase\Models;

use Capell\Core\Concerns\HasCapellTable;
use Capell\KnowledgeBase\Database\Factories\KnowledgeBaseCollectionFactory;
use Capell\KnowledgeBase\Support\OldArticleAddresses;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Override;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $key
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_public
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $visibility_confirmed_at when somebody last said that the visibility is as they mean it
 *
 * @method static KnowledgeBaseCollectionFactory factory($count = null, $state = [])
 */
final class KnowledgeBaseCollection extends Model
{
    use HasCapellTable;

    /** @use HasFactory<KnowledgeBaseCollectionFactory> */
    use HasFactory;

    use SoftDeletes;

    protected static string $factory = KnowledgeBaseCollectionFactory::class;

    protected $table = 'knowledge_base_collections';

    /** @var list<string> */
    protected $fillable = [
        'parent_id',
        'key',
        'title',
        'slug',
        'description',
        'sort_order',
        'is_public',
    ];

    /**
     * @return BelongsTo<KnowledgeBaseCollection, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<KnowledgeBaseCollection, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<KnowledgeBaseArticle, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(KnowledgeBaseArticle::class, 'collection_id');
    }

    #[Override]
    protected static function booted(): void
    {
        // Whoever makes a collection now chooses its visibility. Only those from before the date was kept lack one.
        self::creating(static function (self $collection): void {
            $collection->visibility_confirmed_at ??= now();
        });

        self::updating(static function (self $collection): void {
            OldArticleAddresses::keepBeforeCollectionMoves($collection);
        });

        self::updated(static function (self $collection): void {
            if ($collection->wasChanged('slug')) {
                OldArticleAddresses::release($collection, ...$collection->articles()->get()->all());
            }
        });
    }

    /**
     * @param  Builder<KnowledgeBaseCollection>  $query
     * @return Builder<KnowledgeBaseCollection>
     */
    protected function scopeUnconfirmedPublic(Builder $query): Builder
    {
        return $query->where('is_public', true)->whereNull('visibility_confirmed_at');
    }

    /**
     * @param  Builder<KnowledgeBaseCollection>  $query
     * @return Builder<KnowledgeBaseCollection>
     */
    protected function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'is_public' => 'bool',
            'sort_order' => 'int',
            'visibility_confirmed_at' => 'datetime',
        ];
    }
}

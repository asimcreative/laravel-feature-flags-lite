<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags;

use Illuminate\Database\Eloquent\Model;

/**
 * A row in the feature_flags table.
 *
 * @property int $id
 * @property string $name
 * @property bool $enabled
 * @property int|null $percentage
 * @property list<string>|null $users
 * @property list<string>|null $environments
 * @property string|null $description
 */
class FeatureFlag extends Model
{
    protected $guarded = ['id'];

    public function getTable(): string
    {
        return (string) config('feature-flags.table', 'feature_flags');
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'percentage' => 'integer',
            'users' => 'array',
            'environments' => 'array',
        ];
    }

    public function toFlag(): Flag
    {
        return Flag::fromConfig($this->name, [
            'enabled' => $this->enabled,
            'users' => $this->users ?? [],
            'percentage' => $this->percentage,
            'environments' => $this->environments ?? [],
            'description' => $this->description,
        ], Flag::SOURCE_DATABASE);
    }
}

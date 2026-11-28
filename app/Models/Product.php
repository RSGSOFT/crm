<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A product of the catalogue: something we sell and service.
 */
class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['category' => ProductCategory::class, 'is_active' => 'boolean'];
    }

    public function holdings(): HasMany
    {
        return $this->hasMany(CompanyProduct::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }

    /**
     * The name with the model, as shown in lists: "Scale CAS · CL5200".
     */
    public function fullName(): string
    {
        return filled($this->model) ? $this->name.' · '.$this->model : (string) $this->name;
    }
}

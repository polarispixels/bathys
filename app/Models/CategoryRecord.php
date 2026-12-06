<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The database row for a category. Persistence only: the real Category, with
 * its rules, lives in core/. Like BookRecord, only the persistence adapter,
 * factories, and seeders may touch this class (an architecture test checks);
 * BookRecord also uses it, for its categories relationship.
 *
 * @property string $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class CategoryRecord extends Model
{
    protected $table = 'categories';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'name'];

    // Same format as BookRecord, so every stored instant carries its offset.
    protected $dateFormat = 'Y-m-d H:i:sP';
}

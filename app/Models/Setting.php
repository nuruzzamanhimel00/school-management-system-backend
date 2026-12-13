<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * One settings row. Only the institution logo and favicon rows (see App\Support\InstitutionBranding) carry a picture.
 *
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['group', 'key', 'value'])]
class Setting extends Model implements HasMedia
{
    use HasImage;

    public function imageCollection(): string
    {
        return 'logo';
    }
}

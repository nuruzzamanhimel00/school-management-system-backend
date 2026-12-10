<?php

namespace App\Models;

use Database\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $name_bn
 * @property string $phone
 * @property string|null $email
 * @property string|null $nid
 * @property string|null $occupation
 * @property string|null $address
 * @property string|null $emergency_contact
 * @property string|null $photo_path
 * @property-read User|null $user
 * @property GuardianStudent $pivot set when loaded through Student::guardians()
 */
#[Fillable(['user_id', 'name', 'name_bn', 'phone', 'email', 'nid', 'occupation', 'address', 'emergency_contact', 'photo_path'])]
class Guardian extends Model
{
    /** @use HasFactory<GuardianFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsToMany<Student, $this, GuardianStudent>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student')
            ->using(GuardianStudent::class)
            ->withPivot(['relation', 'is_primary', 'can_receive_email'])
            ->withTimestamps();
    }
}

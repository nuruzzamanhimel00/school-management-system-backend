<?php

namespace App\Models;

use App\Enums\ContactStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $subject
 * @property string $message
 * @property ContactStatus $status
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
#[Fillable(['name', 'email', 'phone', 'subject', 'message', 'status', 'ip_address'])]
class ContactMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ContactStatus::class];
    }
}

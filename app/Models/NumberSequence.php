<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string $scope
 * @property int $last_number
 */
#[Fillable(['key', 'scope', 'last_number'])]
class NumberSequence extends Model {}

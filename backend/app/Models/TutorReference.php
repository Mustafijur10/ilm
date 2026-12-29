<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'phone', 'relation', 'called_at', 'called_by'])]
class TutorReference extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['called_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use App\Domain\Catalog\HasTranslatedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'name_en', 'name_bn', 'sort'])]
class ClassLevel extends Model
{
    use HasTranslatedName;

    public $timestamps = false;

    protected $table = 'class_levels';
}

<?php

namespace App\Domain\Catalog;

/** For tables with name_en and name_bn. */
trait HasTranslatedName
{
    public function name(): string
    {
        return app()->getLocale() === 'bn' ? $this->name_bn : $this->name_en;
    }
}

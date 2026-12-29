<?php

namespace App\Domain\Content;

/** Addresses that staff may put on buttons: our own pages, safe websites, email and phone. */
final class Links
{
    public const string RULE = 'regex:~^(/(?![/\\\\])[^\s\\\\]*|https://[^\s]+|mailto:[^\s]+|tel:\+?[0-9]+)$~';
}

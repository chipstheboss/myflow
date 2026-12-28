<?php

namespace App\Support;

class Site
{
    /** Where a word of the public website's menus leads. Most are parts of its home page, and the contact is at the bottom of every page. */
    public static function link(string $id): string
    {
        return match (true) {
            $id === 'tarifs' => route('pricing'),
            $id === 'contact', request()->routeIs('home') => "#$id",
            default => route('home')."#$id",
        };
    }
}
